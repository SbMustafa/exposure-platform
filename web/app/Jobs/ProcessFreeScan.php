<?php

namespace App\Jobs;

use App\Models\FreeScan;
use App\Notifications\FreeScanResults;
use App\Services\Breach\ProviderRateLimited;
use App\Services\Findings\BreachModule;
use App\Services\Findings\FindingDraft;
use App\Services\Findings\Playbooks;
use App\Services\Findings\ScoreCalculator;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Notification;

/**
 * Runs the landing-page scan and emails the results to the scanned inbox only.
 * The payload is encrypted in the queue, and nothing about the results is stored.
 */
class ProcessFreeScan implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 20;

    public int $maxExceptions = 3;

    public function __construct(public string $freeScanId, public string $email, public string $locale = 'fr')
    {
        $this->onQueue('scans');
    }

    public function middleware(): array
    {
        return [new RateLimited('breach-provider')];
    }

    public function handle(BreachModule $breaches, ScoreCalculator $scores, Playbooks $playbooks): void
    {
        app()->setLocale($this->locale);

        $freeScan = FreeScan::find($this->freeScanId);
        if ($freeScan === null) {
            return;
        }

        try {
            $drafts = collect($breaches->scan($this->email));
        } catch (ProviderRateLimited $e) {
            $this->release($e->retryAfter + 1);

            return;
        }

        $penalty = $drafts->sum(fn (FindingDraft $d) => $d->severity->penalty());
        $score = (int) max(0, round(100 - $penalty));
        $top = $drafts->sortByDesc(fn (FindingDraft $d) => $d->severity->rank())->values();

        $actions = $top->flatMap(fn (FindingDraft $d) => $playbooks->steps($d->type))
            ->unique('key')->take(3)->pluck('title')->all();

        Notification::route('mail', $this->email)->notify((new FreeScanResults(
            freeScanId: $freeScan->id,
            email: $this->email,
            breachCount: $drafts->where('module', BreachModule::MODULE)->whereIn('type', ['breach_password', 'breach_no_password'])->count(),
            topFindings: $top->take(3)->map(fn (FindingDraft $d) => ['title' => $d->title, 'severity' => $d->severity->label()])->all(),
            dataTypes: $drafts->flatMap(fn (FindingDraft $d) => $d->dataTypes)->unique()->values()->all(),
            score: $score,
            grade: $scores->grade($score),
            actions: $actions,
            simulated: $drafts->contains(fn (FindingDraft $d) => $d->isSimulated),
        ))->locale($this->locale));

        $freeScan->update(['status' => 'sent']);
    }
}
