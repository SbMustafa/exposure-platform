<?php

namespace App\Services\Stealer;

use App\Services\Breach\ProviderRateLimited;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Hudson Rock's free infostealer lookups ("Cavalier" OSINT tools). */
final class HudsonRockClient implements StealerSource
{
    public function __construct(private readonly string $baseUrl, private readonly ?string $apiKey, private readonly string $userAgent) {}

    public function forEmail(string $email): array
    {
        $data = $this->get('/search-by-email', ['email' => $email]);

        return array_values(array_map(fn (array $s) => new StealerRecord(
            compromisedAt: ! empty($s['date_compromised']) ? CarbonImmutable::parse($s['date_compromised']) : null,
            malwareFamily: isset($s['stealer_family']) ? mb_substr(strip_tags((string) $s['stealer_family']), 0, 60) : null,
            operatingSystem: isset($s['operating_system']) ? mb_substr(strip_tags((string) $s['operating_system']), 0, 80) : null,
            corporateServices: (int) ($s['total_corporate_services'] ?? 0),
            userServices: (int) ($s['total_user_services'] ?? 0),
        ), array_filter((array) ($data['stealers'] ?? []), 'is_array')));
    }

    public function forDomain(string $domain): ?array
    {
        $data = $this->get('/search-by-domain', ['domain' => $domain]);
        $employees = (int) ($data['employees'] ?? 0);
        $users = (int) ($data['users'] ?? 0);

        return $employees + $users === 0 ? null : [
            'employees' => $employees,
            'users' => $users,
            'last_employee_compromised' => $data['last_employee_compromised'] ?? null,
        ];
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function name(): string
    {
        return 'hudsonrock';
    }

    private function get(string $path, array $query): array
    {
        $response = $this->http()->get($path, $query);
        if ($response->status() === 429) {
            throw new ProviderRateLimited(max(5, (int) $response->header('Retry-After')));
        }
        if (! $response->successful()) {
            throw new RuntimeException('Hudson Rock request failed with HTTP '.$response->status());
        }

        return (array) $response->json();
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders(array_filter(['User-Agent' => $this->userAgent, 'api-key' => $this->apiKey]))
            ->acceptJson()->timeout(25)->connectTimeout(5);
    }
}
