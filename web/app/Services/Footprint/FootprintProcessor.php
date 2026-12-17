<?php

namespace App\Services\Footprint;

use App\Enums\ScanStatus;
use App\Enums\Severity;
use App\Models\Finding;
use App\Models\Scan;
use App\Services\AlertDispatcher;
use App\Services\Findings\FindingDraft;
use App\Services\Findings\FindingSynchronizer;
use App\Services\Findings\ScoreCalculator;

/** Turns the scanner's public-profile lookups for a username into "forgotten account" findings. */
final class FootprintProcessor
{
    public const MODULE = 'footprint';

    /** Categories that reveal private life: shown to the owner only, never in family or company views. */
    public const PRIVATE_CATEGORIES = ['dating', 'health'];

    public function __construct(private readonly FindingSynchronizer $sync, private readonly ScoreCalculator $scores, private readonly AlertDispatcher $alerts) {}

    public function process(Scan $scan, array $payload): void
    {
        $asset = $scan->asset;
        if (! in_array($scan->status, [ScanStatus::Queued, ScanStatus::Running], true)) {
            return;
        }
        if ($asset === null || ($payload['username'] ?? null) !== $asset->value || ($payload['status'] ?? null) !== 'completed') {
            $scan->update(['status' => ScanStatus::Failed, 'error' => (string) ($payload['error'] ?? 'invalid_result'), 'finished_at' => now()]);

            return;
        }

        $accounts = array_filter((array) ($payload['results']['footprint']['accounts'] ?? []), 'is_array');
        $existing = $asset->findings()->where('module', self::MODULE)->get()->keyBy('fingerprint');
        // Identity profile (name) is used only to score how well a found profile matches the person,
        // never to search. Username assets are personal, so the owner is the user.
        $identity = $asset->user?->identity() ?? [];
        $drafts = [];
        foreach ($accounts as $a) {
            $site = mb_substr(strip_tags((string) ($a['site'] ?? '')), 0, 60);
            $fingerprint = hash('sha256', 'account|'.$site);
            if (($a['exists'] ?? null) === true) {
                $drafts[] = $this->draft($asset->value, $site, $a, $identity);
            } elseif (($a['exists'] ?? null) === null && ($old = $existing->get($fingerprint))) {
                // The site did not answer this time: keep what we knew, do not call it deleted.
                $drafts[] = $this->draft($asset->value, $site, ['category' => $old->evidence['category'] ?? 'other', 'profile_url' => $old->evidence['profile_url'] ?? null, 'delete_url' => $old->evidence['delete_url'] ?? null, 'display_name' => $old->evidence['profile_name'] ?? null], $identity);
            }
        }

        $result = $this->sync->sync($asset, self::MODULE, $drafts);
        $asset->update(['last_scanned_at' => now()]);
        $scan->update(['status' => ScanStatus::Completed, 'finished_at' => now(), 'stats' => [
            'results' => count($drafts), 'new' => count($result['new']), 'resolved' => $result['resolved'],
            'sites_checked' => (int) ($payload['results']['footprint']['sites_checked'] ?? 0),
        ]]);
        $this->scores->snapshot($asset->owner());

        $changed = collect([...$result['new'], ...$result['reopened']])->pluck('id');
        $scan->trigger === 'scheduled'
            ? $this->alerts->flushUrgent($asset->owner())
            : Finding::whereIn('id', $changed)->update(['alerted_at' => now()]);
    }

    private function draft(string $username, string $site, array $a, array $identity = []): FindingDraft
    {
        $params = ['site' => $site, 'username' => $username];
        $title = 'Compte :site au nom de :username';
        $summary = 'Un profil public :username existe sur :site. Si vous ne l’utilisez plus, supprimez-le : un compte oublié est rarement protégé (ancien mot de passe, pas de double authentification) et ses données restent exposées. Si ce n’est pas vous, marquez-le comme faux positif.';
        $profile = filter_var($a['profile_url'] ?? null, FILTER_VALIDATE_URL) && str_starts_with((string) $a['profile_url'], 'https://') ? $a['profile_url'] : null;
        $delete = filter_var($a['delete_url'] ?? null, FILTER_VALIDATE_URL) && str_starts_with((string) $a['delete_url'], 'https://') ? $a['delete_url'] : null;
        $profileName = isset($a['display_name']) ? mb_substr(strip_tags((string) $a['display_name']), 0, 80) : null;

        return new FindingDraft(
            module: self::MODULE, type: 'forgotten_account', fingerprint: hash('sha256', 'account|'.$site),
            title: __($title, $params), summary: __($summary, $params), severity: Severity::Low,
            evidence: array_filter([
                'site' => $site,
                'category' => preg_replace('/[^a-z]/', '', (string) ($a['category'] ?? 'other')) ?: 'other',
                'profile_url' => $profile,
                'delete_url' => $delete,
                'profile_name' => $profileName,
                'confidence' => $this->confidence($profileName, $identity),
                '_title' => ['k' => $title, 'p' => $params],
                '_summary' => ['k' => $summary, 'p' => $params],
            ], fn ($v) => $v !== null),
            dataTypes: ['Usernames'], source: 'public-profiles', isSimulated: false, occurredOn: null,
            verifiableByScan: true,
        );
    }

    /**
     * How sure we are the profile is really the person, by comparing its public name to their identity.
     * high = name matches; low = a name is shown but does not match; unknown = no name or no profile set.
     */
    private function confidence(?string $profileName, array $identity): string
    {
        $identityName = trim(($identity['first_name'] ?? '').' '.($identity['last_name'] ?? ''));
        if ($profileName === null || $identityName === '') {
            return 'unknown';
        }

        $norm = fn (string $s) => preg_replace('/[^a-z0-9 ]/', '', str_replace(
            ['é', 'è', 'ê', 'à', 'â', 'î', 'ï', 'ô', 'û', 'ù', 'ç'],
            ['e', 'e', 'e', 'a', 'a', 'i', 'i', 'o', 'u', 'u', 'c'],
            mb_strtolower($s),
        ));
        $profile = $norm($profileName);
        $parts = array_filter(explode(' ', $norm($identityName)), fn ($p) => mb_strlen($p) >= 2);
        if ($parts === []) {
            return 'unknown';
        }
        $hits = count(array_filter($parts, fn ($p) => str_contains($profile, $p)));

        return match (true) {
            $hits === count($parts) => 'high',
            $hits > 0 => 'medium',
            default => 'low',
        };
    }
}
