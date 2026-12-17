<?php

namespace App\Services\Findings;

use App\Enums\FindingStatus;
use App\Models\Asset;
use App\Models\Finding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Merges a module's fresh results with the findings already stored for an asset. */
final class FindingSynchronizer
{
    /**
     * @param  list<FindingDraft>  $drafts
     * @param  list<string>|null  $resolvableTypes  types whose check really ran this time (null = all).
     *                                              A check that failed must not make its findings look fixed.
     * @return array{new: list<Finding>, reopened: list<Finding>, resolved: int, seen: int}
     */
    public function sync(Asset $asset, string $module, array $drafts, ?CarbonImmutable $now = null, ?array $resolvableTypes = null): array
    {
        $now ??= CarbonImmutable::now();
        $result = ['new' => [], 'reopened' => [], 'resolved' => 0, 'seen' => 0];

        // Duplicates inside one scan (same breach from two providers) collapse onto one fingerprint.
        $drafts = collect($drafts)->keyBy('fingerprint');

        DB::transaction(function () use ($asset, $module, $drafts, $now, $resolvableTypes, &$result) {
            $existing = $asset->findings()->where('module', $module)->lockForUpdate()->get()->keyBy('fingerprint');

            foreach ($drafts as $fingerprint => $draft) {
                $finding = $existing->get($fingerprint);
                $attributes = [
                    'type' => $draft->type,
                    'title' => $draft->title,
                    'summary' => $draft->summary,
                    'severity' => $draft->severity,
                    'evidence' => $draft->evidence,
                    'data_types' => $draft->dataTypes,
                    'source' => $draft->source,
                    'is_simulated' => $draft->isSimulated,
                    'occurred_on' => $draft->occurredOn,
                    'last_seen_at' => $now,
                ];

                if ($finding === null) {
                    $result['new'][] = $asset->findings()->create([
                        ...$attributes,
                        'user_id' => $asset->user_id,
                        'organization_id' => $asset->organization_id,
                        'module' => $module,
                        'fingerprint' => $fingerprint,
                        'status' => FindingStatus::New,
                        'first_seen_at' => $now,
                    ]);

                    continue;
                }

                // A verifiable finding still visible after "fixed": the fix did not work (fixed_pending),
                // or the problem came back (fixed).
                if ($draft->verifiableByScan && in_array($finding->status, [FindingStatus::Fixed, FindingStatus::FixedPending], true)) {
                    $cameBack = $finding->status === FindingStatus::Fixed;
                    $attributes += ['status' => FindingStatus::New, 'came_back' => $cameBack, 'resolved_at' => null, 'completed_steps' => []];
                    if ($cameBack) {
                        $result['reopened'][] = $finding;
                    }
                }

                // Worse than before (e.g. a certificate now expiring in 6 days instead of 20): alert again.
                if ($draft->severity->rank() > $finding->severity->rank() && $finding->status->isOpen()) {
                    $attributes['alerted_at'] = null;
                }

                $finding->update($attributes);
                $result['seen']++;
            }

            // Verifiable findings that are no longer seen are confirmed fixed.
            foreach ($existing as $fingerprint => $finding) {
                if (! $drafts->has($fingerprint)
                    && $finding->status->isOpen()
                    && $this->isVerifiableType($finding->type)
                    && ($resolvableTypes === null || in_array($finding->type, $resolvableTypes, true))) {
                    $finding->update(['status' => FindingStatus::Fixed, 'resolved_at' => $now]);
                    $result['resolved']++;
                }
            }
        });

        return $result;
    }

    private function isVerifiableType(string $type): bool
    {
        return app(Playbooks::class)->isVerifiableByScan($type);
    }
}
