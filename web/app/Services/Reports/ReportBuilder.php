<?php

namespace App\Services\Reports;

use App\Enums\FindingStatus;
use App\Enums\Severity;
use App\Models\Organization;
use App\Services\Findings\ActionPlan;
use App\Services\Findings\Playbooks;
use Barryvdh\DomPDF\Facade\Pdf;

/** Executive summary (1-2 pages) and technical report (every finding with fix steps), as PDF. */
final class ReportBuilder
{
    public function __construct(private readonly ActionPlan $plan, private readonly Playbooks $playbooks) {}

    public function data(Organization $org): array
    {
        $open = $this->plan->ordered($org);
        $current = $org->latestScore;
        $monthAgo = $org->scoreSnapshots()->where('created_at', '<=', now()->subMonth())->latest('created_at')->first();

        return [
            'organization' => $org,
            'brandColor' => $org->brandColor(),
            'brandLogo' => $org->brandLogoDataUri(),
            'generatedAt' => now(),
            'score' => $current,
            'previousScore' => $monthAgo?->score,
            'bySeverity' => collect(Severity::ordered())->reject(fn ($s) => $s === Severity::Info)
                ->mapWithKeys(fn ($s) => [$s->value => ['label' => $s->label(), 'count' => $open->where('severity', $s)->count()]]),
            'fixedThisMonth' => $org->findings()->where('status', FindingStatus::Fixed)->where('resolved_at', '>=', now()->subMonth())->count(),
            'newThisMonth' => $org->findings()->where('first_seen_at', '>=', now()->subMonth())->count(),
            'employeesAffected' => $org->assets()->where('is_employee', true)->monitored()->whereHas('findings', fn ($q) => $q->open())->count(),
            'top' => $open->take(5)->map(fn ($f) => ['finding' => $f, 'step' => $this->playbooks->nextStep($f)]),
            'findings' => $open,
            'playbooks' => $this->playbooks,
            'history' => $org->scoreSnapshots()->where('created_at', '>', now()->subMonths(12))->orderBy('created_at')->get(['score', 'created_at']),
        ];
    }

    public function executive(Organization $org): string
    {
        return $this->render('reports.executive', $org);
    }

    public function technical(Organization $org): string
    {
        return $this->render('reports.technical', $org);
    }

    private function render(string $view, Organization $org): string
    {
        // Font subsetting keeps the PDF small; remote resources are never fetched while rendering.
        return Pdf::setOption(['isFontSubsettingEnabled' => true, 'isRemoteEnabled' => false])
            ->loadView($view, $this->data($org))->setPaper('a4')->output();
    }

    public function filename(Organization $org, string $kind): string
    {
        return str($org->name)->slug().'-'.($kind === 'technical' ? __('rapport-technique') : __('synthese')).'-'.now()->format('Y-m').'.pdf';
    }
}
