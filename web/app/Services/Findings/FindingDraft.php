<?php

namespace App\Services\Findings;

use App\Enums\Severity;
use Carbon\CarbonImmutable;

/** What a scan module produces before it is stored as a Finding. */
final readonly class FindingDraft
{
    /** @param list<string> $dataTypes */
    public function __construct(
        public string $module,
        public string $type,
        public string $fingerprint,
        public string $title,
        public string $summary,
        public Severity $severity,
        public array $evidence,
        public array $dataTypes,
        public string $source,
        public bool $isSimulated,
        public ?CarbonImmutable $occurredOn,
        // True when a later scan can tell whether it is fixed (e.g. an open port).
        // A past breach cannot "disappear", so breach findings are not verifiable by scan.
        public bool $verifiableByScan = false,
    ) {}
}
