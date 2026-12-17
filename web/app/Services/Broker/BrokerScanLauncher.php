<?php

namespace App\Services\Broker;

use App\Models\DataBroker;
use App\Models\User;
use App\Services\Domain\ScannerQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Launches a people-search scan for the user's OWN verified identity against the searchable brokers in
 * the catalog. The job id (broker:<ulid>) maps back to the user through a short-lived cache entry — the
 * isolated worker never sees a user id, only the identity fields needed to search.
 */
final class BrokerScanLauncher
{
    public function __construct(private readonly ScannerQueue $queue) {}

    /** @return string|null the scan ulid, or null if there is nothing to scan (no name / no targets) */
    public function start(User $user): ?string
    {
        $identity = $user->identity();
        $name = trim(($identity['first_name'] ?? '').' '.($identity['last_name'] ?? ''));
        if ($name === '') {
            return null;
        }

        $targets = DataBroker::query()->where('is_active', true)->where('searchable', true)
            ->whereNotNull('search_url_pattern')
            ->get(['id', 'name', 'search_url_pattern'])
            ->map(fn (DataBroker $b) => ['id' => $b->id, 'name' => $b->name, 'search_url_pattern' => $b->search_url_pattern])
            ->all();
        if ($targets === []) {
            return null;
        }

        $ulid = (string) Str::ulid();
        Cache::put("broker-scan:{$ulid}", $user->id, now()->addMinutes(20));
        $user->forceFill(['last_broker_scan_at' => now()])->saveQuietly();

        $this->queue->pushBroker("broker:{$ulid}", [
            'name' => $name,
            'first_name' => $identity['first_name'] ?? null,
            'last_name' => $identity['last_name'] ?? null,
            'city' => $identity['city'] ?? null,
            'birth_year' => $identity['birth_year'] ?? null,
        ], $targets);

        return $ulid;
    }
}
