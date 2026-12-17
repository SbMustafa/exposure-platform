<?php

namespace App\Services\Domain;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * HTTP GET to a customer domain from the web app (ownership file check only), protected against SSRF:
 * the host must resolve to public addresses only, and curl is pinned to that address (no DNS rebinding).
 * No redirects are followed.
 */
class SafeHttp
{
    public function __construct(private readonly DnsResolver $dns) {}

    public function getBody(string $host, string $path, int $maxBytes = 4096): ?string
    {
        $ips = $this->dns->ipv4($host);
        if ($ips === [] || array_filter($ips, fn ($ip) => ! $this->isPublic($ip)) !== []) {
            throw new RuntimeException('Host does not resolve to public addresses only.');
        }

        $response = Http::withOptions([
            'allow_redirects' => false,
            'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$ips[0]}"]],
        ])->withHeaders(['User-Agent' => config('app.name').'-verification'])
            ->timeout(8)->connectTimeout(5)
            ->get("https://{$host}{$path}");

        return $response->successful() ? substr($response->body(), 0, $maxBytes) : null;
    }

    /**
     * POST a JSON body to a customer-provided webhook (Slack/Teams), SSRF-guarded like getBody:
     * HTTPS only, host must resolve to public addresses only, curl pinned to that address,
     * no redirects followed. Returns true on a 2xx response.
     */
    public function postJson(string $url, array $payload): bool
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https' || empty($parts['host']) || ! empty($parts['port'])) {
            throw new RuntimeException('Webhook URL must be an https URL on the default port.');
        }
        $host = $parts['host'];
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        $ips = $this->dns->ipv4($host);
        if ($ips === [] || array_filter($ips, fn ($ip) => ! $this->isPublic($ip)) !== []) {
            throw new RuntimeException('Webhook host does not resolve to public addresses only.');
        }

        return Http::withOptions([
            'allow_redirects' => false,
            'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$ips[0]}"]],
        ])->withHeaders(['User-Agent' => config('app.name').'-alerts'])
            ->timeout(8)->connectTimeout(5)
            ->asJson()->post("https://{$host}{$path}", $payload)
            ->successful();
    }

    public function isPublic(string $ip): bool
    {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            && ! str_starts_with($ip, '100.64.') && ! str_starts_with($ip, '0.');
    }
}
