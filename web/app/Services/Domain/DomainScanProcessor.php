<?php

namespace App\Services\Domain;

use App\Enums\ScanStatus;
use App\Enums\Severity;
use App\Models\DomainSnapshot;
use App\Models\Finding;
use App\Models\Scan;
use App\Services\AlertDispatcher;
use App\Services\Breach\BreachSource;
use App\Services\Findings\DataTypes;
use App\Services\Findings\FindingDraft;
use App\Services\Findings\FindingSynchronizer;
use App\Services\Findings\ScoreCalculator;
use App\Services\Stealer\StealerSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Turns a scanner result into findings, an inventory snapshot, a new score and alerts. */
final class DomainScanProcessor
{
    /** Which finding types each scanner check can produce (and therefore resolve when it ran fine). */
    public const TYPES_BY_CHECK = [
        'email' => ['spf_missing', 'spf_multiple', 'spf_permissive', 'spf_no_all', 'spf_too_many_lookups', 'dmarc_missing', 'dmarc_none', 'dmarc_quarantine', 'dkim_not_found', 'mta_sts_missing'],
        'dnssec' => ['dnssec_missing'],
        'expiry' => ['domain_expiring'],
        'subdomains' => ['subdomains_inventory', 'subdomain_takeover', 'dangling_cname'],
        'services' => ['risky_port', 'cve', 'cve_more'],
        'typosquat' => ['lookalike_mx', 'lookalikes_inventory'],
        'reputation' => ['blocklisted_domain', 'blocklisted_ip'],
        'tls' => ['cert_invalid', 'cert_expiring', 'tls_legacy'],
        'http' => ['no_https_redirect', 'hsts_missing', 'headers_missing', 'cookie_insecure', 'version_disclosed', 'outdated_cms'],
    ];

    private const MAX_NEW_ITEM_FINDINGS = 20;

    public function __construct(
        private readonly DomainModule $module,
        private readonly FindingSynchronizer $sync,
        private readonly ScoreCalculator $scores,
        private readonly AlertDispatcher $alerts,
        private readonly BreachSource $breaches,
        private readonly StealerSource $stealers,
    ) {}

    public function process(Scan $scan, array $payload): void
    {
        $asset = $scan->asset;

        if (! in_array($scan->status, [ScanStatus::Queued, ScanStatus::Running], true)) {
            return; // already processed (duplicate delivery)
        }

        // The result must be for this scan's domain: never trust the payload's word for it.
        if ($asset === null || ($payload['domain'] ?? null) !== $asset->value || ($payload['status'] ?? null) !== 'completed') {
            $scan->update(['status' => ScanStatus::Failed, 'error' => (string) ($payload['error'] ?? 'invalid_result'), 'finished_at' => now()]);

            return;
        }

        $results = is_array($payload['results'] ?? null) ? $payload['results'] : [];
        $errors = is_array($payload['errors'] ?? null) ? $payload['errors'] : [];
        $ran = array_values(array_diff((array) ($payload['checks'] ?? []), array_keys($errors)));

        $drafts = $this->module->build($asset->value, $results);
        $previous = DomainSnapshot::where('asset_id', $asset->id)->latest('created_at')->latest('id')->first();
        $snapshot = $this->snapshotData($results, $errors);
        $drafts = [...$drafts, ...$this->newItems($asset->value, $previous?->data, $snapshot, $ran)];

        $resolvable = $this->resolvableTypes($ran, $results);
        // Provider-side lookups (breaches and stealer logs of the whole domain): false = provider down.
        foreach (['employee_breaches' => $this->employeeBreaches($asset->value), 'stealer_domain' => $this->domainStealers($asset->value)] as $type => $draft) {
            if ($draft !== false) {
                if ($draft !== null) {
                    $drafts[] = $draft;
                }
                $resolvable[] = $type;
            }
        }

        $result = $this->sync->sync($asset, DomainModule::MODULE, $drafts, resolvableTypes: $resolvable);

        DomainSnapshot::create(['asset_id' => $asset->id, 'scan_id' => $scan->id, 'data' => $snapshot, 'created_at' => now()]);
        // Keep the last 30 snapshots per domain.
        DomainSnapshot::where('asset_id', $asset->id)->orderByDesc('created_at')->orderByDesc('id')->skip(30)->take(1000)->get()->each->delete();

        $asset->update([
            'last_scanned_at' => now(),
            ...(array_intersect(['tls', 'http'], $ran) ? ['last_light_scan_at' => now()] : []),
        ]);
        $scan->update([
            'status' => ScanStatus::Completed,
            'finished_at' => now(),
            'stats' => [
                'results' => count($drafts), 'new' => count($result['new']), 'reopened' => count($result['reopened']),
                'resolved' => $result['resolved'], 'errors' => array_keys($errors), 'duration_ms' => (int) ($payload['duration_ms'] ?? 0),
            ],
        ]);

        $this->scores->snapshot($asset->owner());

        $changed = collect([...$result['new'], ...$result['reopened']]);
        if ($scan->trigger !== 'scheduled') {
            Finding::whereIn('id', $changed->pluck('id'))->update(['alerted_at' => now()]);
        } else {
            $this->alerts->flushUrgent($asset->owner());
        }
    }

    /** Finding types that may be marked fixed: only those whose check ran and returned a usable answer. */
    private function resolvableTypes(array $ran, array $results): array
    {
        $types = [];
        foreach ($ran as $check) {
            $usable = match ($check) {
                'dnssec' => isset($results['dnssec']['signed']),
                'expiry' => ! empty($results['expiry']['expires_at']),
                default => isset($results[$check]),
            };
            if ($usable) {
                $types = [...$types, ...(self::TYPES_BY_CHECK[$check] ?? [])];
            }
        }

        return $types;
    }

    /** What the inventory page shows, and what the next scan is compared with. */
    private function snapshotData(array $r, array $errors): array
    {
        return [
            'email_grade' => EmailGrade::grade($r['email'] ?? null),
            'email' => isset($r['email']) ? [
                'mx' => $r['email']['mx'] ?? [],
                'spf' => $r['email']['spf']['record'] ?? null,
                'dmarc' => $r['email']['dmarc']['record'] ?? null,
                'dkim_selectors' => $r['email']['dkim_selectors'] ?? [],
                'mta_sts' => (bool) ($r['email']['mta_sts'] ?? false),
            ] : null,
            'dnssec' => $r['dnssec']['signed'] ?? null,
            'expiry' => $r['expiry'] ?? null,
            'subdomains' => array_map(fn ($s) => [
                'name' => $s['name'], 'ips' => $s['ips'] ?? [], 'cname' => $s['cname'] ?? null, 'status' => $s['status'] ?? null,
            ], array_slice($r['subdomains']['subdomains'] ?? [], 0, 300)),
            'hosts' => array_map(fn ($h) => [
                'ip' => $h['ip'], 'ports' => $h['ports'] ?? [], 'tags' => $h['tags'] ?? [], 'hostnames' => $h['hostnames'] ?? [],
            ], $r['services']['hosts'] ?? []),
            'lookalikes_mx' => array_column(array_filter($r['typosquat']['lookalikes'] ?? [], fn ($l) => ! empty($l['has_mx'])), 'domain'),
            'tls' => isset($r['tls']) ? array_intersect_key($r['tls'], array_flip(['host', 'protocol', 'issuer', 'not_after', 'days_left', 'valid', 'tls1_0', 'tls1_1'])) : null,
            'http' => isset($r['http']) ? ['final_url' => $r['http']['final_url'] ?? null, 'status' => $r['http']['status'] ?? null, 'tech' => $r['http']['tech'] ?? []] : null,
            'errors' => array_keys($errors),
        ];
    }

    /**
     * New subdomains, open ports and lookalike domains since the previous scan.
     *
     * @return list<FindingDraft>
     */
    private function newItems(string $domain, ?array $before, array $now, array $ran): array
    {
        if ($before === null) {
            return []; // first scan: everything is "new", nothing to alert about
        }

        $drafts = [];
        $make = function (string $type, string $key, Severity $severity, string $title, string $summary, array $params) use ($domain, &$drafts) {
            $params = ['domain' => $domain, ...$params];
            $drafts[] = new FindingDraft(
                module: DomainModule::MODULE, type: $type, fingerprint: hash('sha256', $type.'|'.$key),
                title: __($title, $params), summary: __($summary, $params), severity: $severity,
                evidence: ['domain' => $domain, ...$params, '_title' => ['k' => $title, 'p' => $params], '_summary' => ['k' => $summary, 'p' => $params]],
                dataTypes: [], source: 'scanner', isSimulated: false, occurredOn: null, verifiableByScan: false,
            );
        };

        if (in_array('subdomains', $ran, true) && ! in_array('subdomains', $before['errors'] ?? [], true)) {
            $new = array_diff(array_column($now['subdomains'], 'name'), array_column($before['subdomains'] ?? [], 'name'));
            foreach (array_slice(array_values($new), 0, self::MAX_NEW_ITEM_FINDINGS) as $name) {
                $make('new_subdomain', $name, Severity::Low, 'Nouveau sous-domaine détecté : :name', 'Un certificat vient d’être émis pour :name. Si personne ne le connaît, c’est peut-être un service créé sans contrôle.', ['name' => $name]);
            }
        }

        if (in_array('services', $ran, true)) {
            $ports = fn (?array $hosts) => collect($hosts ?? [])->reject(fn ($h) => in_array('cdn', $h['tags'] ?? [], true))
                ->flatMap(fn ($h) => array_map(fn ($p) => $h['ip'].':'.$p, $h['ports'] ?? []))->all();
            foreach (array_slice(array_values(array_diff($ports($now['hosts']), $ports($before['hosts'] ?? []))), 0, self::MAX_NEW_ITEM_FINDINGS) as $ipPort) {
                [$ip, $port] = explode(':', $ipPort);
                if (isset(DomainModule::RISKY_PORTS[(int) $port])) {
                    continue; // already a high finding of its own
                }
                $make('new_port', $ipPort, Severity::Low, 'Nouveau port ouvert : :port sur :ip', 'Ce port n’était pas visible lors de l’analyse précédente. Vérifiez qu’il doit bien être accessible depuis Internet.', ['ip' => $ip, 'port' => (int) $port]);
            }
        }

        return $drafts;
    }

    /** Company credentials captured by info-stealers, counts only (HIBP / Hudson Rock domain search). */
    private function domainStealers(string $domain): FindingDraft|null|false
    {
        try {
            $summary = $this->stealers->forDomain($domain);
        } catch (Throwable $e) {
            Log::warning('Domain stealer search failed', ['exception' => class_basename($e)]);

            return false;
        }
        if ($summary === null) {
            return null;
        }

        $last = ! empty($summary['last_employee_compromised']) ? CarbonImmutable::parse($summary['last_employee_compromised']) : null;
        $severity = match (true) {
            $summary['employees'] > 0 && $last?->gt(now()->subDays(90)) => Severity::Critical,
            $summary['employees'] > 0 => Severity::High,
            default => Severity::Medium,
        };
        $params = ['domain' => $domain, 'employees' => $summary['employees'], 'users' => $summary['users'], 'date' => $last?->toDateString() ?? '—'];
        $title = 'Identifiants de :domain volés par des logiciels espions';
        $summaryText = ':employees comptes de salariés et :users comptes d’utilisateurs de vos services ont été copiés depuis des appareils infectés (dernière infection d’un salarié : :date). Ces accès peuvent encore fonctionner.';

        return new FindingDraft(
            module: DomainModule::MODULE, type: 'stealer_domain', fingerprint: hash('sha256', 'stealer_domain|'.$domain),
            title: __($title, $params), summary: __($summaryText, $params), severity: $severity,
            evidence: ['domain' => $domain, 'employees' => $summary['employees'], 'users' => $summary['users'], 'last_employee_compromised' => $last?->toDateString(),
                '_title' => ['k' => $title, 'p' => $params], '_summary' => ['k' => $summaryText, 'p' => $params]],
            dataTypes: ['Passwords', 'Auth tokens'], source: $this->stealers->name(), isSimulated: $this->stealers->isSimulated(), occurredOn: $last,
            verifiableByScan: true,
        );
    }

    /**
     * Company addresses found in breaches (HIBP domain search). Counts only: admins never see
     * an employee's leaked data. Returns false when the provider could not be queried.
     */
    private function employeeBreaches(string $domain): FindingDraft|null|false
    {
        try {
            $byAlias = $this->breaches->domainBreaches($domain);
        } catch (Throwable $e) {
            Log::warning('Domain breach search failed', ['exception' => class_basename($e)]);

            return false;
        }
        if ($byAlias === []) {
            return null;
        }

        $breachNames = array_values(array_unique(array_merge(...array_values($byAlias))));
        $withPasswords = array_filter($breachNames, fn ($n) => array_intersect($this->breaches->breach($n)?->dataClasses ?? [], DataTypes::PASSWORDS) !== []);
        $params = ['domain' => $domain, 'count' => count($byAlias), 'breaches' => count($breachNames)];
        $title = ':count adresses de :domain apparaissent dans des fuites';
        $summary = ':count adresses de votre domaine figurent dans :breaches fuites de données. Ces comptes peuvent servir de porte d’entrée (mots de passe réutilisés, phishing ciblé).';

        return new FindingDraft(
            module: DomainModule::MODULE, type: 'employee_breaches', fingerprint: hash('sha256', 'employee_breaches|'.$domain),
            title: __($title, $params), summary: __($summary, $params),
            severity: $withPasswords !== [] ? Severity::High : Severity::Medium,
            evidence: ['domain' => $domain, 'addresses' => count($byAlias), 'breaches' => $breachNames, 'with_passwords' => count($withPasswords),
                '_title' => ['k' => $title, 'p' => $params], '_summary' => ['k' => $summary, 'p' => $params]],
            dataTypes: [], source: $this->breaches->name(), isSimulated: $this->breaches->isSimulated(), occurredOn: null, verifiableByScan: false,
        );
    }
}
