<?php

namespace App\Jobs;

use App\Enums\AssetType;
use App\Models\Scan;
use App\Services\Domain\DomainScanProcessor;
use App\Services\Footprint\FootprintProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessScannerResult implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public string $scanId, public array $payload)
    {
        $this->onQueue('scans');
    }

    public function handle(): void
    {
        $scan = Scan::with('asset')->find($this->scanId);
        if ($scan === null || $scan->asset === null) {
            return;
        }

        $scan->asset->type === AssetType::Username
            ? app(FootprintProcessor::class)->process($scan, $this->payload)
            : app(DomainScanProcessor::class)->process($scan, $this->payload);
    }
}
