<?php

namespace App\Http\Controllers\Org;

use App\Enums\ScanStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * MSP console: one portfolio view across every organization the signed-in user belongs to.
 * A managed-service provider sees each client's score, trend and open exposures at a glance,
 * sorted worst-first, and can jump into any client's workspace. Cross-workspace by design,
 * so it reads from the user's memberships, not the current Workspace.
 */
class ConsoleController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $rows = $user->organizations()->get()->map(function (Organization $org) use ($user) {
            $open = $org->findings()->open();
            $score = $org->latestScore;
            $monthAgo = $org->scoreSnapshots()->where('created_at', '<=', now()->subMonth())
                ->latest('created_at')->first();

            return [
                'org' => $org,
                'role' => $org->roleOf($user),
                'score' => $score?->score,
                'grade' => $score?->grade,
                'delta' => $score && $monthAgo ? $score->score - $monthAgo->score : null,
                'critical' => (clone $open)->where('severity', 'critical')->count(),
                'high' => (clone $open)->where('severity', 'high')->count(),
                'open' => (clone $open)->count(),
                'employeesAffected' => $org->assets()->where('is_employee', true)->monitored()
                    ->whereHas('findings', fn ($q) => $q->open())->count(),
                'scanning' => $org->scans()->whereIn('status', [ScanStatus::Queued, ScanStatus::Running])->exists(),
            ];
        })->sortByDesc(fn ($r) => [$r['critical'], $r['high'], $r['open']])->values();

        $totals = [
            'organizations' => $rows->count(),
            'critical' => $rows->sum('critical'),
            'high' => $rows->sum('high'),
            'open' => $rows->sum('open'),
            'employeesAffected' => $rows->sum('employeesAffected'),
            'needsAttention' => $rows->filter(fn ($r) => $r['critical'] > 0 || $r['high'] > 0)->count(),
        ];

        return view('pages.console', ['rows' => $rows, 'totals' => $totals]);
    }
}
