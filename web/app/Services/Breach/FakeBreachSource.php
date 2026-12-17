<?php

namespace App\Services\Breach;

use Carbon\CarbonImmutable;

/**
 * Simulated breach data, used until an HIBP API key is configured.
 * Breach names are fictional on purpose, and every finding is flagged as simulated.
 * Results are deterministic per email. An email whose local part contains "clean" has no breach.
 */
final class FakeBreachSource implements BreachSource
{
    private const CATALOG = [
        ['Name' => 'DemoShop', 'Title' => 'DemoShop (simulation)', 'Domain' => 'demoshop.example', 'BreachDate' => '-4 months', 'PwnCount' => 1_250_000, 'DataClasses' => ['Email addresses', 'Passwords', 'Names'], 'IsVerified' => true],
        ['Name' => 'ExampleForum', 'Title' => 'ExampleForum (simulation)', 'Domain' => 'forum.example', 'BreachDate' => '-3 years', 'PwnCount' => 380_000, 'DataClasses' => ['Email addresses', 'Usernames', 'Passwords', 'IP addresses'], 'IsVerified' => true],
        ['Name' => 'SampleTravel', 'Title' => 'SampleTravel (simulation)', 'Domain' => 'travel.example', 'BreachDate' => '-2 years', 'PwnCount' => 2_400_000, 'DataClasses' => ['Email addresses', 'Names', 'Phone numbers', 'Physical addresses', 'Dates of birth'], 'IsVerified' => true],
        ['Name' => 'TestMusic', 'Title' => 'TestMusic (simulation)', 'Domain' => 'music.example', 'BreachDate' => '-7 years', 'PwnCount' => 9_000_000, 'DataClasses' => ['Email addresses', 'Usernames'], 'IsVerified' => true],
        ['Name' => 'MockMarketingList', 'Title' => 'MockMarketingList (simulation)', 'Domain' => '', 'BreachDate' => '-1 years -6 months', 'PwnCount' => 45_000_000, 'DataClasses' => ['Email addresses', 'Names', 'Employers', 'Job titles'], 'IsVerified' => false],
    ];

    public function breachesFor(string $email): array
    {
        if (str_contains(strstr($email, '@', true) ?: $email, 'clean')) {
            return [];
        }

        $seed = crc32(mb_strtolower($email));

        return collect(self::CATALOG)
            ->filter(fn (array $b, int $i) => ($seed >> $i) & 1 || $i === $seed % count(self::CATALOG))
            ->map(fn (array $b) => BreachRecord::fromHibp([
                ...$b,
                'BreachDate' => CarbonImmutable::now()->modify($b['BreachDate'])->toDateString(),
                'AddedDate' => CarbonImmutable::now()->modify($b['BreachDate'])->addMonths(1)->min(CarbonImmutable::now())->toIso8601String(),
                'Description' => "Fuite fictive générée pour la démonstration. Aucune donnée réelle n'est concernée.",
            ]))
            ->values()
            ->all();
    }

    public function pastesFor(string $email): array
    {
        if (str_contains($email, 'clean') || crc32($email) % 3 !== 0) {
            return [];
        }

        return [new PasteRecord('Pastebin', 'sim-'.substr(md5($email), 0, 8), null, CarbonImmutable::now()->subMonths(8), 1200)];
    }

    public function domainBreaches(string $domain): array
    {
        if (str_contains($domain, 'clean')) {
            return [];
        }

        $seed = crc32($domain);
        $aliases = ['contact', 'compta', 'direction', 'rh', 'marie.dupont', 'j.martin', 'commercial', 'support'];
        $result = [];
        foreach ($aliases as $i => $alias) {
            if (($seed >> $i) & 1) {
                $result[$alias] = array_values(array_map(
                    fn ($b) => $b['Name'],
                    array_filter(self::CATALOG, fn ($b, $j) => ($seed >> ($i + $j)) & 1, ARRAY_FILTER_USE_BOTH),
                )) ?: ['DemoShop'];
            }
        }

        return $result;
    }

    public function breach(string $name): ?BreachRecord
    {
        $b = collect(self::CATALOG)->firstWhere('Name', $name);

        return $b ? BreachRecord::fromHibp([...$b, 'BreachDate' => CarbonImmutable::now()->modify($b['BreachDate'])->toDateString()]) : null;
    }

    public function exposedDataTypes(string $email): array
    {
        return []; // breaches carry their own data types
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
