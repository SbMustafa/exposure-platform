<?php

namespace App\Services\Password;

use App\Services\Breach\ProviderRateLimited;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * LeakCheck Pro API v2: returns clear-text passwords found for an address.
 * Queried on demand only; the platform keeps nothing.
 */
final class LeakCheckClient implements LeakedPasswordSource
{
    public function __construct(private readonly string $apiKey, private readonly string $userAgent) {}

    public function forEmail(string $email): array
    {
        $response = Http::withHeaders(['X-API-Key' => $this->apiKey, 'User-Agent' => $this->userAgent])
            ->acceptJson()->timeout(20)->connectTimeout(5)
            ->get('https://leakcheck.io/api/v2/query/'.rawurlencode($email), ['type' => 'email']);

        if ($response->status() === 429) {
            throw new ProviderRateLimited(max(5, (int) $response->header('Retry-After')));
        }
        if ($response->status() === 404) {
            return [];
        }
        if (! $response->successful()) {
            throw new RuntimeException('LeakCheck request failed with HTTP '.$response->status());
        }

        return collect($response->json('result', []))
            ->filter(fn ($r) => filled($r['password'] ?? null))
            ->map(fn ($r) => [
                'password' => (string) $r['password'],
                'source' => isset($r['source']['name']) ? mb_substr(strip_tags((string) $r['source']['name']), 0, 80) : null,
                'last_seen' => $r['source']['breach_date'] ?? null,
            ])
            ->unique('password')->values()->all();
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function name(): string
    {
        return 'leakcheck';
    }
}
