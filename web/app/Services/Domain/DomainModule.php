<?php

namespace App\Services\Domain;

use App\Enums\Severity;
use App\Services\Findings\FindingDraft;
use Carbon\CarbonImmutable;

/**
 * Turns the scanner's raw results for one domain into finding drafts.
 * Severity rules follow the spec: takeover / actively exploited CVE = critical; RDP, SMB, database ports,
 * certificate under 7 days = high; DMARC p=none, lookalike with mail servers, outdated CMS = medium;
 * minor headers = low; inventory = info.
 *
 * Titles and summaries are stored as translation keys + parameters (evidence._title / _summary),
 * so each user reads them in their own language.
 */
final class DomainModule
{
    public const MODULE = 'domain';

    /** Ports that should never be reachable from the internet. */
    public const RISKY_PORTS = [
        21 => ['FTP', Severity::Medium], 23 => ['Telnet', Severity::High], 135 => ['RPC Windows', Severity::High],
        139 => ['NetBIOS', Severity::High], 445 => ['SMB', Severity::High], 1433 => ['SQL Server', Severity::High],
        1521 => ['Oracle', Severity::High], 2375 => ['Docker API', Severity::Critical], 3306 => ['MySQL', Severity::High],
        3389 => ['RDP', Severity::High], 5432 => ['PostgreSQL', Severity::High], 5900 => ['VNC', Severity::High],
        5984 => ['CouchDB', Severity::High], 6379 => ['Redis', Severity::High], 9200 => ['Elasticsearch', Severity::High],
        11211 => ['Memcached', Severity::High], 27017 => ['MongoDB', Severity::High],
    ];

    private const MAX_CVE_FINDINGS = 30;

    private const MAX_LOOKALIKE_FINDINGS = 20;

    private string $domain;

    /** @var list<FindingDraft> */
    private array $drafts = [];

    /** @return list<FindingDraft> */
    public function build(string $domain, array $results): array
    {
        $this->domain = $domain;
        $this->drafts = [];

        if (isset($results['email'])) {
            $this->email($results['email']);
        }
        if (isset($results['dnssec']['signed']) && $results['dnssec']['signed'] === false) {
            $this->add('dnssec_missing', 'dnssec', Severity::Low, 'DNSSEC n’est pas activé sur :domain', 'Sans DNSSEC, un attaquant bien placé peut falsifier les réponses DNS de votre domaine et rediriger vos visiteurs ou vos emails.');
        }
        if (! empty($results['expiry']['expires_at'])) {
            $this->expiry($results['expiry']);
        }
        if (isset($results['subdomains'])) {
            $this->subdomains($results['subdomains']['subdomains'] ?? []);
        }
        if (isset($results['services'])) {
            $this->services($results['services']);
        }
        if (isset($results['typosquat'])) {
            $this->typosquat($results['typosquat']);
        }
        if (isset($results['reputation'])) {
            $this->reputation($results['reputation']);
        }
        if (isset($results['tls'])) {
            $this->tls($results['tls']);
        }
        if (isset($results['http'])) {
            $this->http($results['http']);
        }

        return $this->drafts;
    }

    private function email(array $e): void
    {
        $spf = $e['spf'] ?? null;
        $dmarc = $e['dmarc'] ?? null;
        $hasMx = ! empty($e['mx']);
        $rua = $dmarc['rua'] ?? 'mailto:dmarc@'.$this->domain;

        if (($e['spf_count'] ?? 0) > 1) {
            $this->add('spf_multiple', 'spf', Severity::Medium, 'Plusieurs enregistrements SPF sur :domain', 'Un domaine ne doit avoir qu’un seul enregistrement SPF. Avec plusieurs, les serveurs de messagerie considèrent la configuration comme invalide.', [], [
                'suggested_record' => $this->spfSuggestion($e), 'record_name' => $this->domain,
            ]);
        } elseif ($spf === null) {
            $this->add('spf_missing', 'spf', Severity::Medium, 'Aucun enregistrement SPF sur :domain', 'Sans SPF, rien n’indique quels serveurs ont le droit d’envoyer des emails au nom de votre domaine : il est plus facile de l’usurper.', [], [
                'suggested_record' => $this->spfSuggestion($e), 'record_name' => $this->domain,
            ]);
        } elseif (in_array($spf['all'] ?? null, ['+', '?'], true)) {
            $this->add('spf_permissive', 'spf', $spf['all'] === '+' ? Severity::High : Severity::Medium, 'Votre SPF autorise n’importe quel serveur (:all)', 'La fin de votre enregistrement SPF laisse passer des emails envoyés par n’importe qui en votre nom.', ['all' => $spf['all'].'all'], [
                'current_record' => $spf['record'], 'suggested_record' => $this->spfSuggestion($e), 'record_name' => $this->domain,
            ]);
        } elseif (($spf['all'] ?? null) === null && empty($spf['redirect'])) {
            $this->add('spf_no_all', 'spf', Severity::Low, 'Votre SPF ne se termine pas par une règle « all »', 'Sans règle finale, les serveurs ne savent pas quoi faire des emails envoyés par des serveurs non listés.', [], [
                'current_record' => $spf['record'], 'suggested_record' => $this->spfSuggestion($e), 'record_name' => $this->domain,
            ]);
        }
        if ($spf && ($spf['lookups'] ?? 0) > 10) {
            $this->add('spf_too_many_lookups', 'spf_lookups', Severity::Low, 'Votre SPF dépasse 10 consultations DNS', 'Au-delà de 10, la vérification SPF échoue chez de nombreux destinataires et vos emails légitimes peuvent finir en spam.', [], ['current_record' => $spf['record']]);
        }

        if ($dmarc === null) {
            $this->add('dmarc_missing', 'dmarc', Severity::Medium, 'Aucune politique DMARC sur :domain', 'DMARC dit aux messageries quoi faire d’un email qui usurpe votre domaine. Sans lui, ces emails arrivent dans les boîtes de vos clients.', [], [
                'suggested_record' => "v=DMARC1; p=none; rua={$rua}", 'record_name' => '_dmarc.'.$this->domain,
            ]);
        } elseif (($dmarc['p'] ?? 'none') === 'none') {
            $this->add('dmarc_none', 'dmarc', Severity::Medium, 'DMARC est en mode observation (p=none)', 'Avec p=none, les emails qui usurpent votre domaine sont quand même livrés. N’importe qui peut envoyer un email qui semble venir de vous.', [], [
                'current_record' => $dmarc['record'], 'suggested_record' => "v=DMARC1; p=quarantine; rua={$rua}", 'record_name' => '_dmarc.'.$this->domain,
            ]);
        } elseif ($dmarc['p'] === 'quarantine') {
            $this->add('dmarc_quarantine', 'dmarc', Severity::Low, 'DMARC peut passer de quarantine à reject', 'Les emails usurpés vont en spam au lieu d’être refusés. Une fois vos envois légitimes tous authentifiés, passez à p=reject.', [], [
                'current_record' => $dmarc['record'], 'suggested_record' => "v=DMARC1; p=reject; rua={$rua}", 'record_name' => '_dmarc.'.$this->domain,
            ]);
        }

        if ($hasMx && empty($e['dkim_selectors']) && empty($e['dkim_wildcard'])) {
            $this->add('dkim_not_found', 'dkim', Severity::Low, 'Aucune clé DKIM trouvée parmi les sélecteurs courants', 'DKIM signe vos emails pour prouver qu’ils viennent bien de vous. Votre fournisseur utilise peut-être un sélecteur que nous ne testons pas : vérifiez dans sa console.');
        }
        if ($hasMx && empty($e['mta_sts'])) {
            $this->add('mta_sts_missing', 'mta_sts', Severity::Info, 'MTA-STS n’est pas configuré', 'MTA-STS oblige les serveurs qui vous écrivent à chiffrer la connexion. C’est un plus, pas une urgence.');
        }
    }

    private function spfSuggestion(array $e): string
    {
        if (empty($e['mx']) && empty($e['spf']['includes'])) {
            return 'v=spf1 -all';
        }
        $includes = array_map(fn ($i) => "include:{$i}", array_filter($e['spf']['includes'] ?? []));

        return trim('v=spf1 mx '.implode(' ', $includes).' ~all');
    }

    private function expiry(array $x): void
    {
        $days = (int) floor(now()->diffInDays(CarbonImmutable::parse($x['expires_at']), false));
        $severity = match (true) {
            $days < 0 => Severity::Critical,
            $days <= 30 => Severity::High,
            $days <= 60 => Severity::Medium,
            default => null,
        };
        if ($severity) {
            // The fingerprint includes the expiry date: renewing removes it, the next term creates a new one.
            $this->add('domain_expiring', 'expiry|'.$x['expires_at'], $severity, $days < 0 ? 'Le domaine :domain a expiré' : 'Le domaine :domain expire dans :days jours', 'Un domaine expiré coupe votre site et vos emails, et peut être racheté par quelqu’un d’autre.', ['days' => max(0, $days)], [
                'expires_at' => $x['expires_at'], 'registrar' => $x['registrar'] ?? null,
            ]);
        }
    }

    private function subdomains(array $subs): void
    {
        $live = array_values(array_filter($subs, fn ($s) => ($s['status'] ?? '') === 'ok'));
        if ($subs !== []) {
            $this->add('subdomains_inventory', 'subdomains', Severity::Info, ':count sous-domaines publics trouvés', 'Liste tirée des certificats publics (Certificate Transparency). Chaque sous-domaine oublié est une porte d’entrée possible.', ['count' => count($subs)], [
                'live' => count($live), 'names' => array_slice(array_column($subs, 'name'), 0, 100),
            ]);
        }

        foreach ($subs as $s) {
            if (! empty($s['takeover'])) {
                $this->add('subdomain_takeover', 'takeover|'.$s['name'], Severity::Critical, 'Prise de contrôle possible de :name', ':name pointe vers un service supprimé (:target). N’importe qui pourrait recréer ce service et publier du contenu sous votre nom.', ['name' => $s['name'], 'target' => $s['cname']], [
                    'subdomain' => $s['name'], 'cname' => $s['cname'],
                ]);
            } elseif (! empty($s['dangling'])) {
                $this->add('dangling_cname', 'dangling|'.$s['name'], Severity::Medium, ':name pointe vers une adresse qui n’existe plus', 'Un enregistrement DNS orphelin : inutile au mieux, détournable au pire.', ['name' => $s['name']], [
                    'subdomain' => $s['name'], 'cname' => $s['cname'],
                ]);
            }
        }
    }

    private function services(array $svc): void
    {
        foreach ($svc['hosts'] ?? [] as $host) {
            // CDN / shared hosting addresses are not the customer's servers.
            if (in_array('cdn', $host['tags'] ?? [], true)) {
                continue;
            }
            foreach ($host['ports'] ?? [] as $port) {
                if (! isset(self::RISKY_PORTS[$port])) {
                    continue;
                }
                [$service, $severity] = self::RISKY_PORTS[$port];
                $this->add('risky_port', 'port|'.$host['ip'].'|'.$port, $severity, 'Port :port (:service) ouvert sur Internet', 'Le service :service de l’adresse :ip est accessible depuis tout Internet. Ces services sont parmi les premières cibles des attaques automatisées.', ['port' => $port, 'service' => $service, 'ip' => $host['ip']], [
                    'ip' => $host['ip'], 'port' => $port, 'service' => $service, 'hostnames' => $host['hostnames'] ?? [],
                ]);
            }
        }

        $cves = collect($svc['cves'] ?? [])
            ->sortByDesc(fn ($c) => [(int) ! empty($c['kev']), $c['epss'] ?? 0])
            ->values();
        $hostsByCve = [];
        foreach ($svc['hosts'] ?? [] as $host) {
            foreach ($host['vulns'] ?? [] as $cve) {
                $hostsByCve[$cve][] = $host['ip'];
            }
        }

        foreach ($cves->take(self::MAX_CVE_FINDINGS) as $c) {
            $epss = (float) ($c['epss'] ?? 0);
            $severity = match (true) {
                ! empty($c['kev']) => Severity::Critical,
                $epss >= 0.5 => Severity::High,
                $epss >= 0.1 => Severity::Medium,
                default => Severity::Low,
            };
            $this->add('cve', 'cve|'.$c['id'], $severity, ! empty($c['kev']) ? ':cve activement exploitée, version vulnérable probable' : 'Vulnérabilité :cve probable sur un service exposé', 'Selon la version détectée de vos services exposés, ils sont probablement concernés par :cve. :context', [
                'cve' => $c['id'],
                'context' => ! empty($c['kev']) ? __('Elle figure au catalogue CISA des failles exploitées en ce moment.') : __('Probabilité d’exploitation (EPSS) : :p %.', ['p' => round($epss * 100, 1)]),
            ], ['cve' => $c['id'], 'kev' => (bool) ($c['kev'] ?? false), 'epss' => $c['epss'] ?? null, 'ips' => array_values(array_unique($hostsByCve[$c['id']] ?? []))]);
        }
        if ($cves->count() > self::MAX_CVE_FINDINGS) {
            $this->add('cve_more', 'cve_more', Severity::Info, ':count autres vulnérabilités de moindre priorité', 'Elles sont listées dans l’export technique. Corrigez d’abord celles affichées ici.', ['count' => $cves->count() - self::MAX_CVE_FINDINGS], [
                'cves' => $cves->slice(self::MAX_CVE_FINDINGS)->pluck('id')->all(),
            ]);
        }
    }

    private function typosquat(array $t): void
    {
        $withMx = array_values(array_filter($t['lookalikes'] ?? [], fn ($l) => ! empty($l['has_mx'])));
        foreach (array_slice($withMx, 0, self::MAX_LOOKALIKE_FINDINGS) as $l) {
            $this->add('lookalike_mx', 'lookalike|'.$l['domain'], Severity::Medium, 'Domaine sosie avec serveur mail : :lookalike', ':lookalike ressemble à votre domaine et peut recevoir et envoyer des emails : c’est la configuration typique d’une campagne de phishing.', ['lookalike' => $l['domain']], [
                'lookalike' => $l['domain'], 'technique' => $l['fuzzer'] ?? null,
            ]);
        }
        $others = (int) ($t['total'] ?? 0) - count($withMx);
        if ($others > 0) {
            $this->add('lookalikes_inventory', 'lookalikes', Severity::Info, ':count domaines sosies enregistrés sans serveur mail', 'Ils ressemblent au vôtre. Sans serveur mail, le risque est plus faible, mais ils sont surveillés.', ['count' => $others], [
                'domains' => array_column(array_filter($t['lookalikes'] ?? [], fn ($l) => empty($l['has_mx'])), 'domain'),
            ]);
        }
    }

    private function reputation(array $r): void
    {
        if (($r['domain_dbl'] ?? null) === 'listed') {
            $this->add('blocklisted_domain', 'dbl', Severity::High, ':domain figure sur une liste noire (Spamhaus DBL)', 'Vos emails et vos liens risquent d’être bloqués. Cela signale souvent un site compromis ou un envoi de spam.');
        }
        foreach ($r['mx_ips'] ?? [] as $ip => $status) {
            if ($status === 'listed') {
                $this->add('blocklisted_ip', 'zen|'.$ip, Severity::High, 'Le serveur mail :ip figure sur une liste noire', 'Vos emails sortants risquent d’être refusés ou classés en spam.', ['ip' => $ip], ['ip' => $ip]);
            }
        }
    }

    private function tls(array $t): void
    {
        $host = $t['host'];
        if (empty($t['valid'])) {
            $this->add('cert_invalid', 'cert_invalid|'.$host, Severity::High, 'Le certificat HTTPS de :host n’est pas valide', 'Les navigateurs affichent un avertissement de sécurité, et vos visiteurs ne peuvent pas savoir s’ils parlent bien à votre site. Détail : :error', ['host' => $host, 'error' => (string) ($t['error'] ?? '')], [
                'host' => $host, 'error' => $t['error'] ?? null, 'issuer' => $t['issuer'] ?? null,
            ]);
        }
        $days = (int) ($t['days_left'] ?? 999);
        $severity = match (true) {
            $days < 7 => Severity::High,
            $days < 14 => Severity::Medium,
            $days < 30 => Severity::Low,
            default => null,
        };
        if ($severity && ! empty($t['valid'])) {
            $this->add('cert_expiring', 'cert_expiring|'.$host.'|'.($t['not_after'] ?? ''), $severity, 'Le certificat de :host expire dans :days jours', 'À expiration, votre site affichera une erreur de sécurité.', ['host' => $host, 'days' => max(0, $days)], [
                'host' => $host, 'not_after' => $t['not_after'] ?? null, 'issuer' => $t['issuer'] ?? null,
            ]);
        }
        $legacy = array_keys(array_filter(['TLS 1.0' => ! empty($t['tls1_0']), 'TLS 1.1' => ! empty($t['tls1_1'])]));
        if ($legacy !== []) {
            $this->add('tls_legacy', 'tls_legacy|'.$host, Severity::Medium, 'Protocoles obsolètes acceptés : :protocols', 'Ces versions de TLS ont des faiblesses connues et ne sont plus acceptées par les navigateurs modernes.', ['protocols' => implode(', ', $legacy)], [
                'host' => $host, 'protocols' => $legacy,
            ]);
        }
    }

    private function http(array $h): void
    {
        $host = $h['host'];
        if (($h['https_redirect'] ?? null) === false) {
            $this->add('no_https_redirect', 'no_https_redirect|'.$host, Severity::Medium, 'http://:host ne redirige pas vers HTTPS', 'Un visiteur qui tape l’adresse sans « https » reste sur une connexion non chiffrée.', ['host' => $host], ['host' => $host]);
        }
        if (empty($h['headers']['strict-transport-security'])) {
            $this->add('hsts_missing', 'hsts|'.$host, Severity::Low, 'En-tête HSTS absent sur :host', 'HSTS oblige les navigateurs à toujours utiliser HTTPS pour votre site.', ['host' => $host], [
                'host' => $host, 'suggested_header' => 'Strict-Transport-Security: max-age=31536000; includeSubDomains',
            ]);
        }
        $missing = array_keys(array_filter([
            'Content-Security-Policy' => empty($h['headers']['content-security-policy']),
            'X-Content-Type-Options' => empty($h['headers']['x-content-type-options']),
            'Referrer-Policy' => empty($h['headers']['referrer-policy']),
            'X-Frame-Options / frame-ancestors' => empty($h['frame_protection']),
        ]));
        if ($missing !== []) {
            $this->add('headers_missing', 'headers|'.$host, Severity::Low, 'En-têtes de sécurité manquants sur :host', 'Manquants : :headers. Ils limitent l’impact de failles comme le cross-site scripting ou le clickjacking.', ['host' => $host, 'headers' => implode(', ', $missing)], [
                'host' => $host, 'missing' => $missing,
            ]);
        }
        $weak = array_values(array_filter($h['cookies'] ?? [], fn ($c) => empty($c['secure']) || empty($c['httponly'])));
        if ($weak !== []) {
            $this->add('cookie_insecure', 'cookies|'.$host, Severity::Medium, 'Cookies sans protection sur :host', 'Cookies sans les attributs Secure ou HttpOnly : :cookies. Un cookie de session ainsi exposé peut être volé.', ['host' => $host, 'cookies' => implode(', ', array_column($weak, 'name'))], [
                'host' => $host, 'cookies' => $weak,
            ]);
        }
        foreach ($h['tech'] ?? [] as $t) {
            if (in_array($t['source'], ['server', 'x-powered-by', 'x-aspnet-version'], true) && preg_match('/\d+\.\d+/', $t['value'])) {
                $this->add('version_disclosed', 'version|'.$host.'|'.$t['source'], Severity::Low, 'Version logicielle affichée : :value', 'L’en-tête :header révèle la version exacte de votre logiciel, ce qui aide un attaquant à choisir ses failles.', ['value' => $t['value'], 'header' => $t['source']], [
                    'host' => $host, 'header' => $t['source'], 'value' => $t['value'],
                ]);
            }
        }
        if (! empty($h['wordpress']['outdated'])) {
            $this->add('outdated_cms', 'wordpress|'.$host, Severity::Medium, 'WordPress :version n’est pas à jour (:latest disponible)', 'Les sites WordPress non mis à jour sont la première cible des attaques automatisées.', ['version' => $h['wordpress']['version'], 'latest' => $h['wordpress']['latest']], [
                'host' => $host, 'version' => $h['wordpress']['version'], 'latest' => $h['wordpress']['latest'],
            ]);
        }
    }

    /**
     * @param  array<string, scalar>  $params  replacements for the title and summary
     * @param  array<string, mixed>  $evidence
     */
    private function add(string $type, string $key, Severity $severity, string $title, string $summary, array $params = [], array $evidence = []): void
    {
        $params = ['domain' => $this->domain, ...$params];

        $this->drafts[] = new FindingDraft(
            module: self::MODULE,
            type: $type,
            fingerprint: hash('sha256', $type.'|'.$key),
            title: __($title, $params),
            summary: __($summary, $params),
            severity: $severity,
            evidence: [
                'domain' => $this->domain,
                ...$evidence,
                '_title' => ['k' => $title, 'p' => $params],
                '_summary' => ['k' => $summary, 'p' => $params],
            ],
            dataTypes: [],
            source: 'scanner',
            isSimulated: false,
            occurredOn: null,
            verifiableByScan: ! in_array($type, ['new_subdomain', 'new_port', 'new_lookalike'], true),
        );
    }
}
