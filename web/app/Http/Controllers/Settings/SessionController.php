<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\SecurityLog;
use App\Services\SessionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    public function destroy(Request $request, string $session, SessionManager $sessions, SecurityLog $log): RedirectResponse
    {
        if ($sessions->revoke($request->user(), $session)) {
            $log->record($request->user(), 'sessions_revoked', ['count' => 1]);
        }

        return back()->with('status', __('Session fermée.'));
    }

    public function destroyOthers(Request $request, SessionManager $sessions, SecurityLog $log): RedirectResponse
    {
        $count = $sessions->revokeOthers($request->user());
        $log->record($request->user(), 'sessions_revoked', ['count' => $count]);

        return back()->with('status', $count === 0 ? __('Aucune autre session ouverte.') : trans_choice(':count autre session fermée.|:count autres sessions fermées.', $count));
    }
}
