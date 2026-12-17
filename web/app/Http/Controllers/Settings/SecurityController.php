<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\SessionManager;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecurityController extends Controller
{
    public function __invoke(Request $request, SessionManager $sessions): View
    {
        $user = $request->user();

        return view('settings.security', [
            'user' => $user,
            'passkeys' => $user->passkeys()->latest()->get(),
            'sessions' => $sessions->list($user),
            'events' => $user->securityEvents()->latest('created_at')->latest('id')->limit(30)->get(),
            'pendingTwoFactor' => $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null,
        ]);
    }
}
