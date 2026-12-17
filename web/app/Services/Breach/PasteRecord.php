<?php

namespace App\Services\Breach;

use Carbon\CarbonImmutable;

final readonly class PasteRecord
{
    public function __construct(
        public string $source,
        public string $id,
        public ?string $title,
        public ?CarbonImmutable $date,
        public int $emailCount,
    ) {}

    public static function fromHibp(array $p): self
    {
        return new self(
            source: (string) $p['Source'],
            id: (string) $p['Id'],
            title: isset($p['Title']) ? strip_tags((string) $p['Title']) : null,
            date: ! empty($p['Date']) ? CarbonImmutable::parse($p['Date']) : null,
            emailCount: (int) ($p['EmailCount'] ?? 0),
        );
    }
}
