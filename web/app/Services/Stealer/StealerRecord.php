<?php

namespace App\Services\Stealer;

use Carbon\CarbonImmutable;

/**
 * One infected device on which credentials of this person were captured by an info-stealer.
 * Deliberately not kept: passwords (even masked), logins, IP address, computer name, file paths.
 */
final readonly class StealerRecord
{
    /** @param list<string> $websites domains whose logins were captured, when the source gives them */
    public function __construct(
        public ?CarbonImmutable $compromisedAt,
        public ?string $malwareFamily,
        public ?string $operatingSystem,
        public int $corporateServices,
        public int $userServices,
        public array $websites = [],
    ) {}

    public function key(): string
    {
        return ($this->compromisedAt?->toDateString() ?? 'unknown').'|'.($this->malwareFamily ?? '');
    }
}
