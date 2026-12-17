<?php

namespace App\Support;

use RuntimeException;

/**
 * Keyed hash used to look up personal values (emails, IPs) without storing them in clear text.
 * Uses its own key so that rotating APP_KEY does not break lookups.
 */
final class LookupHash
{
    public static function make(string $purpose, string $value): string
    {
        $key = (string) config('security.lookup_hash_key');

        if (strlen($key) < 32) {
            throw new RuntimeException('LOOKUP_HASH_KEY is missing or too short.');
        }

        return hash_hmac('sha256', $purpose.'|'.$value, $key);
    }

    public static function email(string $email): string
    {
        return self::make('email', self::normalizeEmail($email));
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
