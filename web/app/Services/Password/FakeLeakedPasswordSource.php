<?php

namespace App\Services\Password;

/** Simulated clear-text passwords for development. An address containing "clean" has none. */
final class FakeLeakedPasswordSource implements LeakedPasswordSource
{
    private const POOL = ['Soleil2019!', 'motdepasse123', 'Liverpool92', 'azerty2020', 'Chocolat!7', 'P@ris75000'];

    private const SOURCES = ['DemoShop (simulation)', 'ExampleForum (simulation)', 'Collection combo-list (simulation)'];

    public function forEmail(string $email): array
    {
        if (str_contains(strstr($email, '@', true) ?: $email, 'clean')) {
            return [];
        }

        $seed = crc32('leaked-pw|'.mb_strtolower($email));
        $count = 1 + $seed % 3;
        $entries = [];
        for ($i = 0; $i < $count; $i++) {
            $entries[] = [
                'password' => self::POOL[($seed >> $i) % count(self::POOL)],
                'source' => self::SOURCES[($seed >> ($i + 2)) % count(self::SOURCES)],
                'last_seen' => now()->subDays(60 + ($seed % 900))->toDateString(),
            ];
        }

        // One password per source, no duplicates.
        return array_values(collect($entries)->unique('password')->all());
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
