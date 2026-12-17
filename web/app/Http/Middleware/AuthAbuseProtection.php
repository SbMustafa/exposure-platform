<?php

namespace App\Http\Middleware;

use App\Services\LoginProtection;
use App\Support\ProofOfWork;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Extra protection on Fortify's POST routes, which are registered by the package:
 * anti-bot check on login after 5 failures, sign-up rate limit, and deactivated accounts are refused.
 */
class AuthAbuseProtection
{
    public function __construct(private readonly LoginProtection $protection, private readonly ProofOfWork $pow) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->routeIs('login.store')) {
            if ($this->protection->captchaRequired() && ! $this->pow->verify($request->input('pow'))) {
                throw ValidationException::withMessages(['email' => __('Vérification anti-robot requise. Réessayez.')]);
            }
        }

        if ($request->isMethod('POST') && $request->routeIs('register.store')) {
            $key = 'register:'.$request->ip();
            if (RateLimiter::tooManyAttempts($key, 5)) {
                abort(429);
            }
            RateLimiter::hit($key, 3600);
        }

        $response = $next($request);

        // A deactivated account (deletion pending) can no longer sign in.
        $user = Auth::user();
        if ($user && method_exists($user, 'isActive') && (! $user->isActive() || $user->suspended_at !== null)) {
            $message = $user->suspended_at ? __('Ce compte est suspendu. Contactez le support.') : __('Ce compte est en cours de suppression.');
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => $message]);
        }

        return $response;
    }
}
