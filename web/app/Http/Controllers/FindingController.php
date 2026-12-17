<?php

namespace App\Http\Controllers;

use App\Enums\FindingStatus;
use App\Enums\Severity;
use App\Models\Finding;
use App\Models\User;
use App\Notifications\FindingAssigned;
use App\Services\Audit;
use App\Services\Findings\ActionPlan;
use App\Services\Findings\Playbooks;
use App\Services\Findings\ScoreCalculator;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FindingController extends Controller
{
    public function __construct(private readonly Audit $audit) {}

    public function index(Request $request, ActionPlan $plan, Workspace $ws): View
    {
        $ws->authorize('view_findings');
        $filters = $this->filters($request);

        return view('findings.index', [
            'findings' => $this->filtered($ws, $plan, $filters),
            'filters' => $filters,
            'assets' => $ws->owner()->assets()->orderBy('display_value')->get(['id', 'display_value']),
            'members' => $ws->organization?->members()->orderBy('name')->get() ?? collect(),
            'modules' => ['breach', 'stealer', 'footprint', 'domain'],
            'counts' => ['all' => $ws->owner()->findings()->open()->count()]
                + $ws->owner()->findings()->open()->selectRaw('module, count(*) as n')->groupBy('module')->pluck('n', 'module')->map(fn ($n) => (int) $n)->all(),
        ]);
    }

    /** Bulk actions on the selected findings: assign, mark as false positive, export. */
    public function bulk(Request $request, Workspace $ws, ScoreCalculator $scores): RedirectResponse|StreamedResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['string'],
            'action' => ['required', Rule::in(['assign', 'false_positive', 'export'])],
            'assignee_id' => ['nullable', 'integer'],
            'reason' => ['required_if:action,false_positive', 'nullable', 'string', 'min:5', 'max:1000'],
        ]);
        $ws->authorize($data['action'] === 'export' ? 'view_findings' : 'manage_findings');

        // Only the workspace's own findings, whatever ids were posted.
        $findings = $ws->owner()->findings()->with('asset')->whereIn('id', $data['ids'])->get();

        if ($data['action'] === 'export') {
            return $this->csv($findings);
        }

        if ($data['action'] === 'assign') {
            $assignee = $this->validAssignee($ws, $data['assignee_id'] ?? null);
            $newlyAssigned = $assignee ? $findings->where('assignee_id', '!=', $assignee) : collect();
            $findings->each->update(['assignee_id' => $assignee, 'due_reminded_at' => null]);
            $this->notifyBulkAssignee($ws, $newlyAssigned, $assignee, $request->user());
        } else {
            $findings->each->update(['status' => FindingStatus::FalsePositive, 'status_reason' => $data['reason'], 'resolved_at' => null]);
            $scores->snapshot($ws->owner());
        }

        if ($ws->organization) {
            $this->audit->record($ws->organization, 'finding.bulk_'.$data['action'], trans_choice(':count résultat|:count résultats', $findings->count()), ['ids' => $findings->pluck('id')->all()]);
        }

        return back()->with('status', trans_choice(':count résultat mis à jour.|:count résultats mis à jour.', $findings->count()));
    }

    public function show(Request $request, Finding $finding, Playbooks $playbooks, ActionPlan $plan, Workspace $ws): View|RedirectResponse
    {
        if (! $ws->owns($finding)) {
            // Link from an alert email: enter the finding's workspace if the user belongs to it.
            $target = Workspace::of($request->user(), $finding) ?? abort(404);
            $request->session()->put(Workspace::SESSION_KEY, $target->organization?->id);

            return redirect()->to($request->fullUrl());
        }
        $ws->authorize('view_findings');

        return view('findings.show', [
            'finding' => $finding->load(['asset', 'assignee', 'comments.user']),
            'steps' => $playbooks->steps($finding->type),
            'done' => $finding->completed_steps ?? [],
            'next' => $plan->nextAfter($ws->owner(), $finding),
            'technical' => $request->boolean('technique'),
            'members' => $ws->organization?->members()->orderBy('name')->get() ?? collect(),
            'canManage' => $ws->can('manage_findings'),
        ]);
    }

    /** Ticks or unticks one remediation step. All steps ticked resolves the finding. */
    public function toggleStep(Request $request, Finding $finding, Playbooks $playbooks, ScoreCalculator $scores, Workspace $ws): RedirectResponse
    {
        $this->authorizeFinding($ws, $finding, 'manage_findings');
        $keys = array_column($playbooks->steps($finding->type), 'key');
        $data = $request->validate(['step' => ['required', Rule::in($keys)]]);

        $done = collect($finding->completed_steps ?? []);
        $done = $done->contains($data['step']) ? $done->reject(fn ($k) => $k === $data['step']) : $done->push($data['step']);
        $done = $done->intersect($keys)->values();

        $allDone = $done->count() === count($keys);
        $status = match (true) {
            $allDone => $playbooks->isVerifiableByScan($finding->type) ? FindingStatus::FixedPending : FindingStatus::Fixed,
            $done->isNotEmpty() => FindingStatus::InProgress,
            default => FindingStatus::New,
        };

        // Only move between open/fixed states; leave accepted risks and false positives alone.
        if ($finding->status->isOpen() || $finding->status === FindingStatus::Fixed) {
            $finding->update([
                'completed_steps' => $done->all(),
                'status' => $status,
                'resolved_at' => $status === FindingStatus::Fixed ? now() : null,
            ]);
            $scores->snapshot($ws->owner());
        }

        return redirect()->route('findings.show', $finding);
    }

    public function updateStatus(Request $request, Finding $finding, ScoreCalculator $scores, Workspace $ws): RedirectResponse
    {
        $this->authorizeFinding($ws, $finding, 'manage_findings');

        $data = $request->validate([
            'status' => ['required', Rule::in([FindingStatus::AcceptedRisk->value, FindingStatus::FalsePositive->value, FindingStatus::New->value])],
            'reason' => ['required_unless:status,new', 'nullable', 'string', 'min:5', 'max:1000'],
            'until' => ['required_if:status,accepted_risk', 'nullable', 'date', 'after:today', 'before:+2 years'],
        ], [
            'reason.required_unless' => __('Expliquez en quelques mots pourquoi.'),
            'until.required_if' => __('Choisissez une date à laquelle ce point reviendra.'),
        ]);

        $status = FindingStatus::from($data['status']);
        $finding->update([
            'status' => $status,
            'status_reason' => $status === FindingStatus::New ? null : $data['reason'],
            'accepted_until' => $status === FindingStatus::AcceptedRisk ? $data['until'] : null,
            'completed_steps' => $status === FindingStatus::New ? [] : $finding->completed_steps,
            'resolved_at' => null,
        ]);
        $scores->snapshot($ws->owner());
        if ($ws->organization) {
            $this->audit->record($ws->organization, 'finding.status', $finding->title, ['finding' => $finding->id, 'status' => $status->value, 'reason' => $data['reason'] ?? null]);
        }

        return redirect()->route('findings.show', $finding)->with('status', __('Statut mis à jour.'));
    }

    /** Business: who handles it, and by when. */
    public function assign(Request $request, Finding $finding, Workspace $ws): RedirectResponse
    {
        $this->authorizeFinding($ws, $finding, 'manage_findings');
        abort_unless($ws->isOrganization(), 404);
        $data = $request->validate(['assignee_id' => ['nullable', 'integer'], 'due_on' => ['nullable', 'date', 'after_or_equal:today']]);

        $previous = $finding->assignee_id;
        $newId = $this->validAssignee($ws, $data['assignee_id'] ?? null);
        // Re-arm the due reminder whenever the assignment or due date is touched.
        $finding->update(['assignee_id' => $newId, 'due_on' => $data['due_on'] ?? null, 'due_reminded_at' => null]);
        $this->audit->record($ws->organization, 'finding.assigned', $finding->title, ['finding' => $finding->id, 'assignee' => $finding->assignee_id, 'due_on' => $data['due_on'] ?? null]);
        $this->notifyAssignee($ws, $finding, $newId, $previous, $request->user());

        return back()->with('status', __('Attribution enregistrée.'));
    }

    public function comment(Request $request, Finding $finding, Workspace $ws): RedirectResponse
    {
        $this->authorizeFinding($ws, $finding, 'manage_findings');
        abort_unless($ws->isOrganization(), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $finding->comments()->create(['user_id' => $request->user()->id, 'body' => $data['body'], 'created_at' => now()]);
        $this->audit->record($ws->organization, 'finding.commented', $finding->title, ['finding' => $finding->id]);

        return back();
    }

    public function next(ActionPlan $plan, Workspace $ws): RedirectResponse
    {
        $ws->authorize('view_findings');
        $next = $plan->nextAfter($ws->owner());

        return $next
            ? redirect()->route('findings.show', $next)
            : redirect()->route('dashboard')->with('status', __('Plus rien à traiter. Bravo !'));
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'statut' => ['nullable', Rule::in(['ouverts', 'resolus', 'tous'])],
            'gravite' => ['nullable', Rule::enum(Severity::class)],
            'module' => ['nullable', Rule::in(['breach', 'stealer', 'footprint', 'domain'])],
            'element' => ['nullable', 'string', 'max:30'],
            'responsable' => ['nullable', 'string', 'max:20'],
            'age' => ['nullable', Rule::in(['7', '30', '90'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]) + ['statut' => 'ouverts'];
    }

    private function filtered(Workspace $ws, ActionPlan $plan, array $f): Collection
    {
        $findings = $f['statut'] === 'ouverts'
            ? $plan->ordered($ws->owner())
            : $ws->owner()->findings()->with('asset')
                ->when($f['statut'] === 'resolus', fn ($q) => $q->whereNotIn('status', FindingStatus::openValues()))
                ->orderByDesc('updated_at')->limit(1000)->get();

        return $findings
            ->when($f['gravite'] ?? null, fn ($c, $v) => $c->filter(fn (Finding $x) => $x->severity->value === $v))
            ->when($f['module'] ?? null, fn ($c, $v) => $c->filter(fn (Finding $x) => $x->module === $v))
            ->when($f['element'] ?? null, fn ($c, $v) => $c->filter(fn (Finding $x) => $x->asset_id === $v))
            ->when($f['responsable'] ?? null, fn ($c, $v) => $c->filter(fn (Finding $x) => $v === 'aucun' ? $x->assignee_id === null : (string) $x->assignee_id === $v))
            ->when($f['age'] ?? null, fn ($c, $v) => $c->filter(fn (Finding $x) => $x->first_seen_at->lt(now()->subDays((int) $v))))
            ->when($f['q'] ?? null, fn ($c, $v) => $c->filter(fn (Finding $x) => str_contains(mb_strtolower($x->localizedTitle().' '.$x->asset?->display_value), mb_strtolower($v))))
            ->values();
    }

    private function validAssignee(Workspace $ws, ?int $id): ?int
    {
        if ($id === null) {
            return null;
        }
        abort_unless($ws->organization?->members()->whereKey($id)->exists(), 422);

        return $id;
    }

    /** Email the assignee when a finding becomes theirs — but not when they assigned it to themselves. */
    private function notifyAssignee(Workspace $ws, Finding $finding, ?int $newId, ?int $previous, User $actor): void
    {
        if ($newId === null || $newId === $previous || $newId === $actor->id) {
            return;
        }
        $assignee = $ws->organization?->members()->whereKey($newId)->first();
        $assignee?->notify(new FindingAssigned($finding, 1, $actor->name));
    }

    /** @param  Collection<int, Finding>  $newlyAssigned */
    private function notifyBulkAssignee(Workspace $ws, Collection $newlyAssigned, ?int $assignee, User $actor): void
    {
        if ($assignee === null || $assignee === $actor->id || $newlyAssigned->isEmpty()) {
            return;
        }
        $user = $ws->organization?->members()->whereKey($assignee)->first();
        $first = $newlyAssigned->sortByDesc(fn (Finding $f) => $f->severity->rank())->first();
        $user?->notify(new FindingAssigned($first, $newlyAssigned->count(), $actor->name));
    }

    private function authorizeFinding(Workspace $ws, Finding $finding, string $ability): void
    {
        abort_unless($ws->owns($finding), 404);
        $ws->authorize($ability);
    }

    private function csv(Collection $findings): StreamedResponse
    {
        return response()->streamDownload(function () use ($findings) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['element', 'title', 'severity', 'status', 'module', 'type', 'first_seen', 'assignee', 'due_on'], ';');
            foreach ($findings as $f) {
                $row = [$f->asset?->display_value, $f->localizedTitle(), $f->severity->value, $f->status->value, $f->module, $f->type,
                    $f->first_seen_at->toDateString(), $f->assignee?->name, $f->due_on?->toDateString()];
                // Neutralise spreadsheet formulas (CSV injection).
                fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v, $row), ';');
            }
            fclose($out);
        }, 'resultats-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
