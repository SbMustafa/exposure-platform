<?php

namespace App\Services\Domain;

use App\Enums\Severity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Landing-page domain teaser: passive checks only (third-party data, the domain is not touched),
 * and only counts by severity plus the email security grade (public anyway). Details need verification.
 * Kept one hour in the cache, never in the database.
 */
final class FreeDomainTeaser
{
    public const CHECKS = ['email', 'dnssec', 'expiry', 'subdomains', 'services', 'reputation'];

    private const TTL = 3600;

    public function __construct(private readonly ScannerQueue $queue, private readonly DomainModule $module) {}

    /** Starts a teaser, or reuses the one computed for this domain in the last hour. */
    public function start(string $domain): string
    {
        $existing = Cache::get('teaser-domain:'.$domain);
        if ($existing && Cache::has('teaser:'.$existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();
        Cache::put('teaser:'.$id, ['domain' => $domain, 'status' => 'pending'], self::TTL);
        Cache::put('teaser-domain:'.$domain, $id, self::TTL);
        $this->queue->push('free:'.$id, $domain, self::CHECKS, verified: false);

        return $id;
    }

    public function get(string $id): ?array
    {
        return Str::isUuid($id) ? Cache::get('teaser:'.$id) : null;
    }

    public function complete(string $id, array $payload): void
    {
        $teaser = $this->get($id);
        if ($teaser === null || ($payload['domain'] ?? null) !== $teaser['domain']) {
            return;
        }

        if (($payload['status'] ?? null) !== 'completed') {
            Cache::put('teaser:'.$id, [...$teaser, 'status' => 'failed'], self::TTL);

            return;
        }

        $results = (array) ($payload['results'] ?? []);
        $counts = array_fill_keys(['critical', 'high', 'medium', 'low'], 0);
        foreach ($this->module->build($teaser['domain'], $results) as $draft) {
            if ($draft->severity !== Severity::Info) {
                $counts[$draft->severity->value]++;
            }
        }

        Cache::put('teaser:'.$id, [
            ...$teaser,
            'status' => 'done',
            'counts' => $counts,
            'email_grade' => EmailGrade::grade($results['email'] ?? null),
            'subdomains' => count($results['subdomains']['subdomains'] ?? []),
        ], self::TTL);
    }
}
