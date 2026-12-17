<?php

namespace App\Http\Controllers\Org;

use App\Http\Controllers\Controller;
use App\Models\Finding;
use App\Services\Audit;
use App\Services\Reports\ReportBuilder;
use App\Support\Workspace;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Workspace $ws): View
    {
        abort_unless($ws->isOrganization(), 404);

        return view('org.reports', ['organization' => $ws->organization, 'canTechnical' => $ws->can('view_findings')]);
    }

    public function download(string $kind, Workspace $ws, ReportBuilder $reports, Audit $audit): Response
    {
        abort_unless($ws->isOrganization() && in_array($kind, ['executive', 'technical'], true), 404);
        // The executive summary is for everyone (viewers included); the technical report has details.
        $ws->authorize($kind === 'technical' ? 'view_findings' : 'view_dashboard');

        $pdf = $kind === 'technical' ? $reports->technical($ws->organization) : $reports->executive($ws->organization);
        $audit->record($ws->organization, 'report.downloaded', $kind);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$reports->filename($ws->organization, $kind).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Machine-readable export of every finding, for an MSP to feed its own tooling or client report.
     * It carries only what the technical report already shows — asset values are the masked
     * display_value, never the raw exposed data.
     */
    public function export(string $format, Workspace $ws, Audit $audit): StreamedResponse
    {
        abort_unless($ws->isOrganization() && in_array($format, ['csv', 'json'], true), 404);
        $ws->authorize('view_findings');

        $org = $ws->organization;
        $findings = $org->findings()->with(['asset', 'assignee'])->get()
            ->sortByDesc(fn (Finding $f) => [$f->severity->rank(), $f->first_seen_at->timestamp])
            ->values();
        $audit->record($org, 'report.exported', $format);

        $base = str($org->name)->slug().'-resultats-'.now()->format('Y-m-d');

        return $format === 'json'
            ? $this->json($org->name, $findings, $base)
            : $this->csv($findings, $base);
    }

    /** @param  Collection<int, Finding>  $findings */
    private function csv(Collection $findings, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($findings) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8
            fputcsv($out, ['element', 'type', 'titre', 'gravite', 'statut', 'source', 'vu_le', 'derniere_fois', 'assigne_a'], ';');
            foreach ($findings as $f) {
                fputcsv($out, array_map($this->safeCell(...), [
                    $f->asset?->display_value,
                    $f->type,
                    $f->localizedTitle(),
                    $f->severity->label(),
                    $f->status->label(),
                    $f->source,
                    $f->first_seen_at?->toDateString(),
                    $f->last_seen_at?->toDateString(),
                    $f->assignee?->name,
                ]), ';');
            }
            fclose($out);
        }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /** Neutralises CSV/formula injection: a cell a spreadsheet would run as a formula is prefixed with a quote. */
    private function safeCell(?string $value): ?string
    {
        if ($value !== null && $value !== '' && str_contains("=+-@\t\r", $value[0])) {
            return "'".$value;
        }

        return $value;
    }

    /** @param  Collection<int, Finding>  $findings */
    private function json(string $orgName, Collection $findings, string $filename): StreamedResponse
    {
        $payload = [
            'organization' => $orgName,
            'generated_at' => now()->toIso8601String(),
            'count' => $findings->count(),
            'findings' => $findings->map(fn (Finding $f) => [
                'asset' => $f->asset?->display_value,
                'module' => $f->module,
                'type' => $f->type,
                'title' => $f->localizedTitle(),
                'summary' => $f->localizedSummary(),
                'severity' => $f->severity->value,
                'status' => $f->status->value,
                'source' => $f->source,
                'first_seen_at' => $f->first_seen_at?->toIso8601String(),
                'last_seen_at' => $f->last_seen_at?->toIso8601String(),
                'resolved_at' => $f->resolved_at?->toIso8601String(),
                'assignee' => $f->assignee?->name,
            ])->all(),
        ];

        return response()->streamDownload(
            fn () => print (json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            $filename.'.json',
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'],
        );
    }
}
