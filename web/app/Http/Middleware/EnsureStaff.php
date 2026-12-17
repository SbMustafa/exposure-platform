<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back-office gate: a staff role, and a second factor (TOTP or passkey) is mandatory for staff.
 * Non-staff get a 404: the back-office does not advertise itself.
 */
class EnsureStaff
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        abort_unless($user && $user->staff_role && ($roles === [] || in_array($user->staff_role, $roles, true)), 404);

        if (! $user->hasTwoFactorEnabled() && ! $user->passkeys()->exists()) {
            return redirect()->route('settings.security')
                ->with('status', __('Le back-office exige la double authentification ou une passkey. Activez-la pour continuer.'));
        }

        return $next($request);
    }
}
