<?php

namespace App\Support;

/** Normalises what a user types ("https://www.Exemple.fr/page") into a domain ("exemple.fr"). */
final class DomainName
{
    private const PATTERN = '/^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/';

    /** Names that must never be scanned. */
    private const RESERVED_TLDS = ['local', 'localhost', 'internal', 'intranet', 'lan', 'home', 'corp', 'test', 'invalid', 'onion', 'arpa'];

    public static function normalize(string $input): ?string
    {
        $value = mb_strtolower(trim($input));
        $value = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $value);
        $value = preg_replace('#[/?\#:].*$#', '', $value);
        $value = rtrim($value, '.');
        if (str_starts_with($value, 'www.')) {
            $value = substr($value, 4);
        }

        if ($value === '' || filter_var($value, FILTER_VALIDATE_IP)) {
            return null;
        }

        $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($value, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : $value;
        if (! is_string($ascii) || ! preg_match(self::PATTERN, $ascii)) {
            return null;
        }

        $tld = substr($ascii, strrpos($ascii, '.') + 1);

        return in_array($tld, self::RESERVED_TLDS, true) ? null : $ascii;
    }
}
