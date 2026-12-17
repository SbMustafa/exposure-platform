<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Self-hosted anti-bot check (proof of work, ALTCHA-style). No third-party CAPTCHA, no tracking:
 * the browser must find a number whose SHA-256 with a salt matches the challenge (~1 s of CPU),
 * which is cheap for a person and expensive for a bot sending thousands of requests.
 */
final class ProofOfWork
{
    private const TTL = 600;

    public function __construct(private readonly int $maxNumber = 100_000) {}

    /** @return array{salt: string, challenge: string, max: int, expires: int, signature: string} */
    public function issue(): array
    {
        $salt = bin2hex(random_bytes(12));
        $number = random_int(0, $this->maxNumber);
        $challenge = hash('sha256', $salt.$number);
        $expires = time() + self::TTL;

        return [
            'salt' => $salt,
            'challenge' => $challenge,
            'max' => $this->maxNumber,
            'expires' => $expires,
            'signature' => $this->sign($salt, $challenge, $expires),
        ];
    }

    public function verify(?string $payload): bool
    {
        $data = json_decode(base64_decode((string) $payload, true) ?: '', true);
        if (! is_array($data) || ! isset($data['salt'], $data['challenge'], $data['expires'], $data['signature'], $data['number'])) {
            return false;
        }

        if (! is_int($data['expires']) || $data['expires'] < time()) {
            return false;
        }

        if (! hash_equals($this->sign((string) $data['salt'], (string) $data['challenge'], $data['expires']), (string) $data['signature'])) {
            return false;
        }

        if (! hash_equals((string) $data['challenge'], hash('sha256', $data['salt'].(int) $data['number']))) {
            return false;
        }

        // Each solved challenge works once.
        return Cache::add('pow:'.$data['challenge'], true, self::TTL);
    }

    private function sign(string $salt, string $challenge, int $expires): string
    {
        return hash_hmac('sha256', "{$salt}|{$challenge}|{$expires}", (string) config('app.key'));
    }
}
