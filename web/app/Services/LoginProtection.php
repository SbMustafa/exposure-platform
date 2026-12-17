<?php

namespace App\Services;

use Illuminate\Support\Facades\RateLimiter;

/** Counts failed logins per IP; past 5 failures the login form requires the anti-bot check. */
final class LoginProtection
{
    public const CAPTCHA_AFTER = 5;

    public function recordFailure(): void
    {
        RateLimiter::hit($this->key(), 3600);
    }

    public function clearFailures(): void
    {
        RateLimiter::clear($this->key());
    }

    public function captchaRequired(): bool
    {
        return RateLimiter::attempts($this->key()) >= self::CAPTCHA_AFTER;
    }

    private function key(): string
    {
        return 'login-failures:'.request()->ip();
    }
}
