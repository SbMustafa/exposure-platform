<?php

namespace App\Http\Controllers\Removal;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\RemovalMandate;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The electronic mandate the owner (a person, or an organization through an owner/admin) signs before
 * the platform may send GDPR requests on their behalf. Signing is logged with a timestamp and IP; it
 * can be revoked at any time.
 */
class MandateController extends Controller
{
    public function show(Workspace $ws): View
    {
        return view('removal.mandate', [
            'mandate' => $ws->owner()->activeMandate(),
            'version' => config('removal.mandate_version'),
            'scope' => $this->scopeText(),
            'isOrg' => $ws->isOrganization(),
        ]);
    }

    public function sign(Request $request, Workspace $ws): RedirectResponse
    {
        $this->authorize($ws);
        $request->validate(['accept' => ['accepted']]);

        $owner = $ws->owner();
        RemovalMandate::create([
            'user_id' => $request->user()->id, // the signer, for audit
            'organization_id' => $owner instanceof Organization ? $owner->id : null,
            'version' => config('removal.mandate_version'),
            'scope' => $this->scopeText(),
            'signed_at' => now(),
            'signature_ip' => $request->ip(),
        ]);

        return redirect()->route('removal.index')->with('status', __('Mandat signé. Vous pouvez maintenant lancer des demandes de suppression.'));
    }

    public function revoke(Request $request, Workspace $ws): RedirectResponse
    {
        $this->authorize($ws);

        $owner = $ws->owner();
        $query = $owner instanceof Organization
            ? RemovalMandate::where('organization_id', $owner->id)
            : RemovalMandate::where('user_id', $owner->id)->whereNull('organization_id');
        $query->whereNull('revoked_at')->update(['revoked_at' => now()]);

        return back()->with('status', __('Mandat révoqué. Aucune nouvelle demande ne sera envoyée en votre nom.'));
    }

    /** Signing or revoking an organization mandate is reserved to owners and admins. */
    private function authorize(Workspace $ws): void
    {
        if ($ws->isOrganization()) {
            $ws->authorize('manage_members');
        }
    }

    private function scopeText(): string
    {
        return __('J’autorise la plateforme à envoyer en mon nom, auprès des courtiers de données et services tiers concernés, des demandes fondées sur le RGPD (accès, effacement, opposition, retrait du consentement, déréférencement), et à assurer leur suivi jusqu’à leur aboutissement. Je peux révoquer ce mandat à tout moment.');
    }
}
