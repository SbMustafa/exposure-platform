<?php

namespace App\Services\Breach;

use Carbon\CarbonImmutable;

/** One breach as returned by a breach provider, normalised. */
final readonly class BreachRecord
{
    /** @param list<string> $dataClasses */
    public function __construct(
        public string $name,
        public string $title,
        public ?string $domain,
        public ?CarbonImmutable $breachDate,
        public ?CarbonImmutable $addedDate,
        public int $pwnCount,
        public array $dataClasses,
        public bool $isVerified,
        public bool $isSensitive,
        public bool $isSpamList,
        public string $description,
    ) {}

    public static function fromHibp(array $b): self
    {
        return new self(
            name: (string) $b['Name'],
            title: (string) ($b['Title'] ?? $b['Name']),
            domain: ($b['Domain'] ?? '') ?: null,
            breachDate: ! empty($b['BreachDate']) ? CarbonImmutable::parse($b['BreachDate']) : null,
            addedDate: ! empty($b['AddedDate']) ? CarbonImmutable::parse($b['AddedDate']) : null,
            pwnCount: (int) ($b['PwnCount'] ?? 0),
            dataClasses: array_values(array_map('strval', $b['DataClasses'] ?? [])),
            isVerified: (bool) ($b['IsVerified'] ?? true),
            isSensitive: (bool) ($b['IsSensitive'] ?? false),
            isSpamList: (bool) ($b['IsSpamList'] ?? false),
            // HIBP descriptions contain HTML: keep plain text only, never render provider HTML.
            description: trim(html_entity_decode(strip_tags((string) ($b['Description'] ?? '')), ENT_QUOTES | ENT_HTML5)),
        );
    }
}
