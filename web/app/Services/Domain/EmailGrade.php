<?php

namespace App\Services\Domain;

/** Email security grade (A to F) from SPF, DMARC, DKIM and MTA-STS. Public information, shown even in the teaser. */
final class EmailGrade
{
    public static function score(?array $email): ?int
    {
        if ($email === null) {
            return null;
        }

        $spf = $email['spf'] ?? null;
        $dmarc = $email['dmarc'] ?? null;
        $points = 0;

        if ($spf && ($email['spf_count'] ?? 1) === 1) {
            $strict = in_array($spf['all'] ?? null, ['-', '~'], true) || ! empty($spf['redirect']);
            $points += $strict ? 30 : 10;
        }

        if ($dmarc) {
            $points += 20 + match ($dmarc['p'] ?? null) {
                'reject' => 30,
                'quarantine' => 15,
                default => 0,
            };
        }

        $hasMail = ! empty($email['mx']);
        // A domain that sends no mail does not need DKIM / MTA-STS.
        $points += ! $hasMail || ! empty($email['dkim_selectors']) || ! empty($email['dkim_wildcard']) ? 15 : 0;
        $points += ! $hasMail || ! empty($email['mta_sts']) ? 5 : 0;

        return $points;
    }

    public static function grade(?array $email): ?string
    {
        $score = self::score($email);

        return match (true) {
            $score === null => null,
            $score >= 85 => 'A',
            $score >= 70 => 'B',
            $score >= 50 => 'C',
            $score >= 30 => 'D',
            default => 'F',
        };
    }
}
