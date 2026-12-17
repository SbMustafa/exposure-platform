<?php

namespace App\Services\Password;

interface LeakedPasswordSource
{
    /**
     * Clear-text passwords found for an address. Fetched on demand, never stored by the platform.
     *
     * @return list<array{password: string, source: ?string, last_seen: ?string}>
     */
    public function forEmail(string $email): array;

    public function isSimulated(): bool;

    public function name(): string;
}
