<?php

namespace App\Http\Controllers;

use App\Enums\ScanStatus;
use App\Services\ScanLauncher;
use App\Support\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\RateLimiter;

class ScanStatusController extends Controller
{
    /** Polled by the page while an analysis runs (counts only, no personal data). */
    public function show(Workspace $ws): JsonResponse
    {
        $owner = $ws->owner();

        return response()->json([
            'scanning' => $owner->scans()->whereIn('status', [ScanStatus::Queued, ScanStatus::Running])->count(),
            'open' => $owner->findings()->open()->count(),
        ])->header('Cache-Control', 'no-store');
    }

    /** Re-analyses every verified item of the workspace (each one at most every 10 minutes). */
    public function scanAll(Workspace $ws, ScanLauncher $scans): RedirectResponse
    {
        $ws->authorize('run_scans');
        $started = 0;
        foreach ($ws->owner()->assets()->verified()->monitored()->get() as $asset) {
            $key = 'manual-scan:'.$asset->id;
            if (RateLimiter::tooManyAttempts($key, 1)) {
                continue;
            }
            if ($scans->start($asset, 'manual')) {
                RateLimiter::hit($key, 600);
                $started++;
            }
        }

        return back()->with('status', $started
            ? trans_choice(':count analyse lancée.|:count analyses lancées.', $started)
            : __('Tout a déjà été analysé il y a moins de 10 minutes.'));
    }
}
