<?php

namespace App\Services\Domain;

use Illuminate\Support\Facades\Redis;

/** Jobs to the isolated scanner worker, results back, through the dedicated scanner Redis. */
class ScannerQueue
{
    public const JOBS = 'scanner:jobs';

    public const RESULTS = 'scanner:results';

    public const PASSIVE = ['email', 'dnssec', 'expiry', 'subdomains', 'services', 'typosquat', 'reputation'];

    public const LIGHT = ['tls', 'http'];

    /** @param list<string> $checks */
    public function push(string $id, string $domain, array $checks, bool $verified): void
    {
        Redis::connection('scanner')->rpush(self::JOBS, json_encode([
            'id' => $id,
            'domain' => $domain,
            'checks' => array_values($checks),
            // Light checks touch the target: the worker runs them only for verified domains.
            'verified' => $verified,
            'issued_at' => now()->timestamp,
        ]));
    }

    /** Public-profile lookups for a verified username (account footprint). */
    public function pushFootprint(string $id, string $username): void
    {
        Redis::connection('scanner')->rpush(self::JOBS, json_encode([
            'id' => $id, 'kind' => 'footprint', 'username' => $username, 'verified' => true, 'issued_at' => now()->timestamp,
        ]));
    }

    /**
     * People-search / broker lookup for the user's own verified identity.
     *
     * @param  array<string, mixed>  $identity  name, first_name, last_name, city, birth_year
     * @param  list<array{id:int, name:string, search_url_pattern:string}>  $targets
     */
    public function pushBroker(string $id, array $identity, array $targets): void
    {
        Redis::connection('scanner')->rpush(self::JOBS, json_encode([
            'id' => $id, 'kind' => 'broker', 'identity' => $identity, 'targets' => array_values($targets),
            'verified' => true, 'issued_at' => now()->timestamp,
        ]));
    }

    /** Blocks up to $timeout seconds for one result. */
    public function pop(int $timeout = 5): ?array
    {
        $item = Redis::connection('scanner')->blpop([self::RESULTS], $timeout);
        if (! $item) {
            return null;
        }

        $data = json_decode($item[1], true);

        return is_array($data) ? $data : null;
    }
}
