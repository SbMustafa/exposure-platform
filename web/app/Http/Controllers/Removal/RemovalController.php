<?php

namespace App\Http\Controllers\Removal;

use App\Enums\RemovalMethod;
use App\Enums\RemovalStatus;
use App\Enums\RemovalType;
use App\Http\Controllers\Controller;
use App\Models\BrokerListing;
use App\Models\DataBroker;
use App\Models\Finding;
use App\Models\RemovalRequest;
use App\Services\Broker\BrokerScanLauncher;
use App\Services\Removal\CnilComplaint;
use App\Services\Removal\RemovalLetter;
use App\Services\Removal\RemovalLifecycle;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The removal tracker and the actions on a single request, for the current workspace (a person, or an
 * organization through an owner/admin). No request is created or sent without an active mandate. The
 * identity-based broker scanner is personal only — an organization has no single identity to search.
 */
class RemovalController extends Controller
{
    public function index(Request $request, Workspace $ws): View
    {
        $this->authorizeRemoval($ws);
        $owner = $ws->owner();
        $isOrg = $ws->isOrganization();
        $requests = $owner->removalRequests()->with('broker')->latest()->get();

        $completed = $requests->where('status', RemovalStatus::Completed)
            ->filter(fn (RemovalRequest $r) => $r->sent_at && $r->completed_at);
        $medianDays = $this->median($completed->map(fn (RemovalRequest $r) => $r->sent_at->diffInDays($r->completed_at))->all());

        // Footprint accounts not yet sent to the engine — the spec's "one click" account cleanup.
        $eligibleFindings = $owner->findings()->open()->where('module', 'footprint')
            ->whereDoesntHave('removalRequests')->with('asset')->get();

        return view('removal.index', [
            'mandate' => $owner->activeMandate(),
            'requests' => $requests,
            'brokers' => DataBroker::where('is_active', true)->orderBy('name')->get(),
            'eligibleFindings' => $eligibleFindings,
            'isOrg' => $isOrg,
            // The identity scanner and its listings make sense only for a person.
            'listings' => $isOrg ? collect() : $request->user()->brokerListings()->active()->with('broker')->get()
                ->sortByDesc(fn ($l) => ['high' => 3, 'medium' => 2, 'low' => 1][$l->confidence] ?? 0)->values(),
            'canScanBrokers' => ! $isOrg && filled($request->user()->identity()['last_name'] ?? null),
            'counts' => [
                'total' => $requests->count(),
                'pending' => $requests->filter(fn (RemovalRequest $r) => $r->status->isOpen())->count(),
                'completed' => $completed->count(),
                'medianDays' => $medianDays,
            ],
        ]);
    }

    public function store(Request $request, Workspace $ws): RedirectResponse
    {
        $this->authorizeRemoval($ws);
        $owner = $ws->owner();
        abort_unless($owner->hasActiveMandate(), 403, __('Un mandat signé est requis.'));

        $data = $request->validate([
            'finding_id' => ['nullable', 'string', 'exists:findings,id'],
            'data_broker_id' => ['nullable', 'integer', 'exists:data_brokers,id'],
            'type' => ['required', 'in:'.implode(',', array_map(fn ($t) => $t->value, RemovalType::cases()))],
        ]);
        abort_if(empty($data['finding_id']) && empty($data['data_broker_id']), 422);

        $type = RemovalType::from($data['type']);

        if (! empty($data['finding_id'])) {
            $finding = Finding::where('id', $data['finding_id'])->firstOrFail();
            abort_unless($ws->owns($finding), 404);
            $removal = $owner->removalRequests()->create([
                'finding_id' => $finding->id, 'asset_id' => $finding->asset_id,
                'target_name' => $finding->localizedTitle(), 'type' => $type,
                'method' => RemovalMethod::Email, 'legal_basis' => $type->legalBasis(),
            ]);
        } else {
            $broker = DataBroker::findOrFail($data['data_broker_id']);
            $removal = $owner->removalRequests()->create([
                'data_broker_id' => $broker->id, 'target_name' => $broker->name, 'type' => $type,
                'method' => $broker->removal_method, 'legal_basis' => $type->legalBasis(),
            ]);
        }

        $removal->record('created');

        return redirect()->route('removal.show', $removal)->with('status', __('Demande créée. Relisez la lettre avant de l’envoyer.'));
    }

    /** Delist a specific URL from Google search (personal-info removal or EU right to be forgotten). */
    public function storeGoogle(Request $request, Workspace $ws): RedirectResponse
    {
        $this->authorizeRemoval($ws);
        $owner = $ws->owner();
        abort_unless($owner->hasActiveMandate(), 403, __('Un mandat signé est requis.'));
        $data = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
            'kind' => ['required', 'in:personal_info,rtbf'],
        ]);

        $removal = $owner->removalRequests()->create([
            'target_name' => 'Google',
            'target_url' => $data['url'],
            'type' => RemovalType::Delisting,
            'method' => RemovalMethod::WebForm,
            'legal_basis' => RemovalType::Delisting->legalBasis(),
        ]);
        $removal->record('created', $data['kind']);

        return redirect()->route('removal.show', $removal)->with('status', __('Demande de déréférencement créée.'));
    }

    public function show(Request $request, RemovalRequest $removal, CnilComplaint $complaints, Workspace $ws): View
    {
        $this->authorizeRemoval($ws);
        abort_unless($ws->owns($removal), 404);

        return view('removal.show', [
            'removal' => $removal->load('broker', 'events', 'asset'),
            'canComplain' => $complaints->isAvailable($removal),
            'googleForms' => config('removal.google_forms'),
        ]);
    }

    public function letter(Request $request, RemovalRequest $removal, RemovalLetter $letters, Workspace $ws): Response
    {
        $this->authorizeRemoval($ws);
        abort_unless($ws->owns($removal), 404);
        abort_unless($ws->owner()->hasActiveMandate(), 403);

        return response($letters->pdf($removal), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$letters->filename($removal).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Launch a people-search scan for the user's own identity. Personal space only. */
    public function scanBrokers(Request $request, BrokerScanLauncher $launcher, Workspace $ws): RedirectResponse
    {
        abort_if($ws->isOrganization(), 404);
        $launched = $launcher->start($request->user());

        return back()->with('status', $launched
            ? __('Recherche lancée. Les résultats apparaîtront ici dans quelques instants.')
            : __('Complétez votre profil d’identité (nom) pour lancer la recherche.'));
    }

    public function confirmListing(Request $request, BrokerListing $listing, Workspace $ws): RedirectResponse
    {
        abort_if($ws->isOrganization(), 404);
        abort_unless((int) $listing->user_id === (int) $request->user()->id, 404);
        $listing->update(['status' => $request->boolean('dismiss') ? 'dismissed' : 'confirmed']);

        return back()->with('status', __('Merci, c’est noté.'));
    }

    public function complaint(Request $request, RemovalRequest $removal, CnilComplaint $complaints, Workspace $ws): Response
    {
        $this->authorizeRemoval($ws);
        abort_unless($ws->owns($removal), 404);
        abort_unless($complaints->isAvailable($removal), 404);

        return response($complaints->pdf($removal), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$complaints->filename($removal).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Advance the lifecycle. In assisted mode the user records what happened after they send the letter. */
    public function transition(Request $request, RemovalRequest $removal, RemovalLifecycle $lifecycle, Workspace $ws): RedirectResponse
    {
        $this->authorizeRemoval($ws);
        abort_unless($ws->owns($removal), 404);
        $data = $request->validate([
            'action' => ['required', 'in:sent,acknowledged,completed,refused,remind'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        match ($data['action']) {
            'sent' => $lifecycle->markSent($removal),
            'acknowledged' => $lifecycle->markAcknowledged($removal),
            'completed' => $lifecycle->markCompleted($removal),
            'refused' => $lifecycle->markRefused($removal, $data['reason'] ?? null),
            'remind' => $lifecycle->remind($removal),
        };

        return back()->with('status', __('Suivi mis à jour.'));
    }

    /** Managing an organization's removals is reserved to owners and admins; personal is unrestricted. */
    private function authorizeRemoval(Workspace $ws): void
    {
        if ($ws->isOrganization()) {
            $ws->authorize('manage_members');
        }
    }

    /** @param  array<int>  $values */
    private function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $mid = intdiv(count($values), 2);

        return (int) round(count($values) % 2 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2);
    }
}
