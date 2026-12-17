<?php

namespace App\Services\Breach;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * LeakCheck free public API: real breach data, no key, no payment. Returns which breaches an address
 * is in (name + date) and the data types exposed across them — never passwords. That is exactly what
 * the platform needs. Limitation: data types are given globally, not per breach, so each breach lists
 * the overall exposed data (slightly over-attributed vs HIBP's per-breach precision).
 */
final class LeakCheckPublicSource implements BreachSource
{
    private const MAX_BREACHES = 50;

    private const FIELD_MAP = [
        'password' => 'Passwords', 'email' => 'Email addresses', 'username' => 'Usernames', 'profile_name' => 'Usernames',
        'phone' => 'Phone numbers', 'address' => 'Physical addresses', 'street' => 'Physical addresses', 'zip' => 'Physical addresses',
        'city' => 'Geographic locations', 'state' => 'Geographic locations', 'province' => 'Geographic locations',
        'region' => 'Geographic locations', 'district' => 'Geographic locations', 'country' => 'Geographic locations', 'origin' => 'Geographic locations',
        'dob' => 'Dates of birth', 'ip' => 'IP addresses', 'ip1' => 'IP addresses', 'ip2' => 'IP addresses',
        'name' => 'Names', 'first_name' => 'Names', 'last_name' => 'Names', 'middle_name' => 'Names', 'full_name' => 'Names',
        'ssn' => 'Social security numbers', 'gender' => 'Genders', 'company_name' => 'Employers',
    ];

    /** @var array<string, array> */
    private array $cache = [];

    public function __construct(private readonly string $userAgent) {}

    public function breachesFor(string $email): array
    {
        // Per breach: presence only (name + date). Data types come globally, in exposedDataTypes().
        return collect($this->fetch($email)['sources'] ?? [])
            ->sortByDesc('date')
            ->take(self::MAX_BREACHES)
            ->map(fn (array $s) => new BreachRecord(
                name: (string) $s['name'],
                title: (string) $s['name'],
                domain: str_contains((string) $s['name'], '.') ? mb_strtolower((string) $s['name']) : null,
                breachDate: ! empty($s['date']) ? CarbonImmutable::parse($s['date'].'-01') : null,
                addedDate: null,
                pwnCount: 0,
                dataClasses: [],
                isVerified: true,
                isSensitive: false,
                isSpamList: false,
                description: '',
            ))
            ->values()->all();
    }

    public function exposedDataTypes(string $email): array
    {
        return $this->mapFields((array) ($this->fetch($email)['fields'] ?? []));
    }

    private function fetch(string $email): array
    {
        return $this->cache[$email] ??= $this->request($email);
    }

    private function request(string $email): array
    {
        $response = Http::withHeaders(['User-Agent' => $this->userAgent])
            ->acceptJson()->timeout(20)->connectTimeout(5)
            ->get('https://leakcheck.io/api/public', ['check' => $email]);

        if ($response->status() === 429) {
            throw new ProviderRateLimited(max(5, (int) $response->header('Retry-After')));
        }
        if (! $response->successful()) {
            throw new RuntimeException('LeakCheck request failed with HTTP '.$response->status());
        }

        // "not found" comes back as success:false with no sources; treat as no breach.
        return $response->json('success') ? (array) $response->json() : ['sources' => [], 'fields' => []];
    }

    public function pastesFor(string $email): array
    {
        return [];
    }

    public function domainBreaches(string $domain): array
    {
        return []; // not available on the free public API
    }

    public function breach(string $name): ?BreachRecord
    {
        return null;
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function name(): string
    {
        return 'leakcheck';
    }

    /** @param list<string> $fields */
    private function mapFields(array $fields): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($f) => self::FIELD_MAP[mb_strtolower((string) $f)] ?? null,
            $fields,
        ))));
    }
}
