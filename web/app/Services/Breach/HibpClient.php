<?php

namespace App\Services\Breach;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Have I Been Pwned API v3. Requires a paid API key. */
final class HibpClient implements BreachSource
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly string $userAgent,
    ) {}

    public function breachesFor(string $email): array
    {
        $response = $this->get('/breachedaccount/'.rawurlencode($email), ['truncateResponse' => 'false']);

        return $response === null ? [] : array_map(BreachRecord::fromHibp(...), $response->json());
    }

    public function pastesFor(string $email): array
    {
        $response = $this->get('/pasteaccount/'.rawurlencode($email));

        return $response === null ? [] : array_map(PasteRecord::fromHibp(...), $response->json() ?? []);
    }

    public function domainBreaches(string $domain): array
    {
        $response = $this->get('/breacheddomain/'.rawurlencode($domain));

        return $response === null ? [] : (array) $response->json();
    }

    public function breach(string $name): ?BreachRecord
    {
        // The breach catalogue is public and rarely changes: cache it for a day.
        $data = cache()->remember('hibp:breach:'.$name, 86400, fn () => $this->get('/breach/'.rawurlencode($name))?->json());

        return $data ? BreachRecord::fromHibp($data) : null;
    }

    public function exposedDataTypes(string $email): array
    {
        return []; // breaches carry their own data types
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function name(): string
    {
        return 'hibp';
    }

    /** Returns null on 404 (account not found = no result). */
    private function get(string $path, array $query = []): ?Response
    {
        $response = $this->http()->get($path, $query);

        if ($response->status() === 404) {
            return null;
        }

        if ($response->status() === 429) {
            throw new ProviderRateLimited(max(1, (int) $response->header('Retry-After')));
        }

        if (! $response->successful()) {
            // Never include the email or the API key in the error message.
            throw new RuntimeException('HIBP request failed with HTTP '.$response->status());
        }

        return $response;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders(['hibp-api-key' => $this->apiKey, 'user-agent' => $this->userAgent])
            ->acceptJson()
            ->timeout(15)
            ->connectTimeout(5);
    }
}
