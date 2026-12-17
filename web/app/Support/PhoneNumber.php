<?php

namespace App\Support;

final class PhoneNumber
{
    /** Normalise to a simple international form: a leading + (if given) and digits only. */
    public static function normalize(string $input): ?string
    {
        $raw = trim($input);
        $plus = str_starts_with($raw, '+') || str_starts_with($raw, '00');
        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === null || strlen($digits) < 8 || strlen($digits) > 15) {
            return null;
        }
        // France: 0X XX... with no country code -> +33X...
        if (! $plus && str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '+33'.substr($digits, 1);
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        return '+'.ltrim($digits, '0');
    }

    public static function mask(string $phone): string
    {
        $visible = mb_substr($phone, -2);

        return str_repeat('•', max(2, mb_strlen($phone) - 2)).$visible;
    }
}
