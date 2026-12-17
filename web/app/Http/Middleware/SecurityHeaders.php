<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Strict Content Security Policy with a per-request nonce, plus HSTS in production. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();
        $nonce = Vite::cspNonce();

        $response = $next($request);

        // Horizon's dashboard ships its own inline assets; it is restricted to staff anyway.
        if ($request->is(config('horizon.path', 'horizon').'*')) {
            return $response;
        }

        $dev = app()->isLocal() && is_file(public_path('hot')) ? ' http://localhost:5173 ws://localhost:5173' : '';

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'".$dev,
            "style-src 'self' 'nonce-{$nonce}'".$dev,
            "img-src 'self' data:",
            "font-src 'self'",
            // The password checker queries Pwned Passwords directly from the browser (k-anonymity).
            "connect-src 'self' https://api.pwnedpasswords.com".$dev,
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);

        $response->headers->set('Content-Security-Policy', $csp);

        if (config('security.hsts')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=63072000; includeSubDomains; preload');
        }

        return $response;
    }
}
