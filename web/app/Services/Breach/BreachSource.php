<?php

namespace App\Services\Breach;

interface BreachSource
{
    /** @return list<BreachRecord> */
    public function breachesFor(string $email): array;

    /** @return list<PasteRecord> */
    public function pastesFor(string $email): array;

    /**
     * Breaches of every address on a domain (HIBP domain search: the domain must also be verified on HIBP's side).
     *
     * @return array<string, list<string>> alias (local part) => breach names
     */
    public function domainBreaches(string $domain): array;

    /** Breach catalogue entry by name (to know which data types leaked). */
    public function breach(string $name): ?BreachRecord;

    /**
     * Data types exposed across the address's breaches, when the provider only gives them globally
     * (not per breach). Empty when each breach already carries its own data types.
     *
     * @return list<string>
     */
    public function exposedDataTypes(string $email): array;

    /** True when results are simulated (no API key configured). */
    public function isSimulated(): bool;

    public function name(): string;
}
