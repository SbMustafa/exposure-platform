<?php

namespace App\Jobs;

use App\Enums\AssetType;
use App\Enums\ScanStatus;
use App\Models\Finding;
use App\Models\Scan;
use App\Services\AlertDispatcher;
use App\Services\Breach\ProviderRateLimited;
use App\Services\Findings\BreachModule;
use App\Services\Findings\FindingSynchronizer;
use App\Services\Findings\ScoreCalculator;
use App\Services\Findings\StealerModule;
use App\Services\PlatformSettings;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Log;
use Throwable;

class ScanAsset implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 20;

    public int $maxExceptions = 3;

    public int $timeout = 120;

    public int $uniqueFor = 900;

    public function __construct(public Scan $scan)
    {
        $this->onQueue('scans');
    }

    public function uniqueId(): string
    {
        return $this->scan->asset_id;
    }

    /** Respects the breach provider's request quota across all workers. */
    public function middleware(): array
    {
        return [new RateLimited('breach-provider')];
    }

    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(BreachModule $breaches, FindingSynchronizer $sync, ScoreCalculator $scores): void
    {
        $asset = $this->scan->asset;

        // Rule zero: never scan an asset that is not verified (it may have expired since queuing).
        if ($asset === null || ! $asset->isVerified() || ! $asset->ownerIsActive()) {
            $this->scan->update(['status' => ScanStatus::Failed, 'error' => 'asset_not_verified', 'finished_at' => now()]);

            return;
        }

        $this->scan->update(['status' => ScanStatus::Running, 'started_at' => now()]);

        try {
            $drafts = $breaches->scan($asset->value, $asset->type->value);
        } catch (ProviderRateLimited $e) {
            $this->scan->update(['status' => ScanStatus::Queued]);
            $this->release($e->retryAfter + 1);

            return;
        }

        $result = $sync->sync($asset, BreachModule::MODULE, $drafts);

        // Stealer logs are keyed on email only. If the provider is down, its findings are left untouched
        // (neither created nor resolved) and the breach results still count.
        if ($asset->type === AssetType::Email) {
            try {
                if (! app(PlatformSettings::class)->moduleEnabled('stealer')) {
                    throw new \RuntimeException('stealer module switched off');
                }
                $stealerDrafts = app(StealerModule::class)->scan($asset->value, $asset->is_employee);
                $stealer = $sync->sync($asset, StealerModule::MODULE, $stealerDrafts);
                $drafts = [...$drafts, ...$stealerDrafts];
                $result['new'] = [...$result['new'], ...$stealer['new']];
                $result['reopened'] = [...$result['reopened'], ...$stealer['reopened']];
            } catch (Throwable $e) {
                Log::warning('Stealer log lookup failed', ['scan' => $this->scan->id, 'exception' => class_basename($e)]);
            }
        }

        $asset->update(['last_scanned_at' => now()]);
        $this->scan->update([
            'status' => ScanStatus::Completed,
            'finished_at' => now(),
            'stats' => [
                'results' => count($drafts),
                'new' => count($result['new']),
                'reopened' => count($result['reopened']),
                'resolved' => $result['resolved'],
            ],
        ]);

        $scores->snapshot($asset->owner());

        // Findings found by a scan the user started (first scan, manual) are on their screen already:
        // only monitoring scans produce alerts.
        $changed = collect([...$result['new'], ...$result['reopened']]);
        if ($this->scan->trigger !== 'scheduled') {
            Finding::whereIn('id', $changed->pluck('id'))->update(['alerted_at' => now()]);
        } else {
            Finding::whereIn('id', collect($result['reopened'])->pluck('id'))->update(['alerted_at' => null]);
            app(AlertDispatcher::class)->flushUrgent($asset->owner());
        }
    }

    public function failed(?Throwable $e): void
    {
        // Store only the exception class: messages may contain provider details.
        $this->scan->update([
            'status' => ScanStatus::Failed,
            'error' => $e ? class_basename($e) : 'unknown',
            'finished_at' => now(),
        ]);
    }
}
