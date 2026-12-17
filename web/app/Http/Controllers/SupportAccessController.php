<?php

namespace App\Http\Controllers;

use App\Models\SupportAccessGrant;
use App\Services\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The customer decides whether support may see their account, and can revoke at any time. */
class SupportAccessController extends Controller
{
    public function index(Request $request): View
    {
        return view('settings.support-access', ['grants' => $request->user()->supportGrants()->with('staff:id,name')->latest()->limit(20)->get()]);
    }

    public function decide(Request $request, SupportAccessGrant $grant, SecurityLog $log): RedirectResponse
    {
        abort_unless($grant->user_id === $request->user()->id, 404);
        $data = $request->validate(['decision' => ['required', 'in:approve,deny,revoke']]);

        match ($data['decision']) {
            'approve' => $grant->isPending() ? $grant->update(['approved_at' => now(), 'expires_at' => now()->addDay()]) : null,
            'deny' => $grant->isPending() ? $grant->update(['denied_at' => now()]) : null,
            'revoke' => $grant->update(['expires_at' => now()]),
        };
        $log->record($request->user(), 'support_access_'.$data['decision']);

        return back()->with('status', __('Réponse enregistrée.'));
    }
}
