<?php

namespace App\Services\Stealer;

interface StealerSource
{
    /** @return list<StealerRecord> */
    public function forEmail(string $email): array;

    /**
     * Credentials of a whole domain found in stealer logs (counts only).
     *
     * @return array{employees: int, users: int, last_employee_compromised: ?string}|null null when nothing is known
     */
    public function forDomain(string $domain): ?array;

    public function isSimulated(): bool;

    public function name(): string;
}
