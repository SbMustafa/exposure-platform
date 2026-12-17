<?php

namespace App\Http\Controllers;

use App\Enums\FindingStatus;
use App\Enums\ScanStatus;
use App\Enums\Severity;
use App\Services\Breach\BreachSource;
use App\Services\Findings\ActionPlan;
use App\Services\Findings\Playbooks;
use App\Services\Plans;
use App\Support\Workspace;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ActionPlan $plan, Playbooks $playbooks, Workspace $ws, Plans $plans): View
    {
        $owner = $ws->owner();
        $ordered = $plan->ordered($owner);
        $common = [
            'score' => $owner->latestScore,
            'history' => $owner->scoreSnapshots()->where('created_at', '>', now()->subMonths(12))->orderBy('created_at')->get(['score', 'created_at']),
            'topActions' => $ordered->take(3)->map(fn ($f) => ['finding' => $f, 'step' => $playbooks->nextStep($f)]),
            'openCount' => $ordered->count(),
            'scanning' => $owner->scans()->whereIn('status', [ScanStatus::Queued, ScanStatus::Running])->exists(),
            'simulated' => app(BreachSource::class)->isSimulated(),
        ];

        if (! $ws->isOrganization()) {
            $user = $request->user();

            $open = $user->findings()->open();

            return view('pages.dashboard', $common + [
                'fixedCount' => $user->findings()->where('status', 'fixed')->count(),
                // One card per kind of exposure, each linking to the matching filtered list.
                'categories' => [
                    ['label' => 'Fuites de données', 'icon' => 'database', 'count' => (clone $open)->where('module', 'breach')->count(), 'url' => route('findings.index', ['module' => 'breach']), 'hint' => 'services piratés contenant vos données'],
                    ['label' => 'Mots de passe exposés', 'icon' => 'key', 'count' => (clone $open)->where('type', 'breach_password')->count(), 'url' => route('findings.index', ['module' => 'breach']), 'hint' => 'à changer en priorité'],
                    ['label' => 'Logiciels espions', 'icon' => 'bug', 'count' => (clone $open)->where('module', 'stealer')->count(), 'url' => route('findings.index', ['module' => 'stealer']), 'hint' => 'appareils infectés ayant volé vos identifiants'],
                    ['label' => 'Comptes trouvés', 'icon' => 'eye', 'count' => (clone $open)->where('module', 'footprint')->count(), 'url' => route('accounts.index'), 'hint' => 'profils publics à votre nom'],
                ],
                'assets' => $user->assets()->monitored()
                    ->withCount(['findings as open_findings_count' => fn ($q) => $q->open()])
                    ->withExists(['scans as is_scanning' => fn ($q) => $q->whereIn('status', [ScanStatus::Queued, ScanStatus::Running])])
                    ->orderBy('created_at')->get(),
                'recent' => $user->findings()->with('asset')->latest('first_seen_at')->limit(6)->get(),
                'lastScanAt' => $user->scans()->where('status', ScanStatus::Completed)->max('finished_at'),
                'mfaEnabled' => $user->hasTwoFactorEnabled() || $user->passkeys()->exists(),
            ]);
        }

        // Executive view: plain language, no details (readable by every role, including viewers).
        $org = $ws->organization;
        $monthAgo = $owner->scoreSnapshots()->where('created_at', '<=', now()->subMonth())->latest('created_at')->first()
            ?? $owner->scoreSnapshots()->oldest('created_at')->first();

        return view('pages.org-dashboard', $common + [
            'organization' => $org,
            'previousScore' => $monthAgo?->score,
            'bySeverity' => collect(Severity::ordered())->reject(fn ($s) => $s === Severity::Info)
                ->mapWithKeys(fn ($s) => [$s->value => $ordered->where('severity', $s)->count()]),
            'fixedThisMonth' => $owner->findings()->where('status', FindingStatus::Fixed)->where('resolved_at', '>=', now()->startOfMonth())->count(),
            'employeesAffected' => $owner->assets()->where('is_employee', true)->monitored()->whereHas('findings', fn ($q) => $q->open())->count(),
            'employeesTotal' => $owner->assets()->where('is_employee', true)->monitored()->count(),
            'domains' => $owner->assets()->where('type', 'domain')->get(),
            'plan' => $plans->of($org),
            'paused' => $plans->isPaused($org),
        ]);
    }
}
