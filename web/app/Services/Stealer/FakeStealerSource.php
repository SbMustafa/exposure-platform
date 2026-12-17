<?php

namespace App\Services\Stealer;

use Carbon\CarbonImmutable;

/**
 * Simulated infostealer data for development, flagged as simulated in the interface.
 * Deterministic per email; an address containing "clean" is never infected.
 */
final class FakeStealerSource implements StealerSource
{
    public function forEmail(string $email): array
    {
        $seed = crc32('stealer|'.mb_strtolower($email));
        if (str_contains($email, 'clean') || $seed % 3 !== 0) {
            return [];
        }

        return [new StealerRecord(
            compromisedAt: CarbonImmutable::now()->subDays(20 + $seed % 400)->startOfDay(),
            malwareFamily: ['RedLine', 'Lumma', 'Vidar', 'StealC'][$seed % 4],
            operatingSystem: 'Windows 10 Pro x64',
            corporateServices: $seed % 4,
            userServices: 5 + $seed % 40,
            websites: array_slice(['google.com', 'facebook.com', 'amazon.fr', 'netflix.com', 'paypal.com', 'impots.gouv.fr', 'office.com'], 0, 3 + $seed % 4),
        )];
    }

    public function forDomain(string $domain): ?array
    {
        $seed = crc32('stealer-domain|'.$domain);

        return str_contains($domain, 'clean') || $seed % 2 ? null : [
            'employees' => 1 + $seed % 5,
            'users' => $seed % 30,
            'last_employee_compromised' => CarbonImmutable::now()->subDays(10 + $seed % 200)->toIso8601String(),
        ];
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function name(): string
    {
        return 'simulation';
    }
}
