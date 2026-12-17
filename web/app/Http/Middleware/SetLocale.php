<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Language: the user's setting, else the visitor's choice, else the browser's preference (fr/en). */
class SetLocale
{
    public const SUPPORTED = ['fr', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale
            ?? $request->session()->get('locale')
            ?? $request->getPreferredLanguage(self::SUPPORTED)
            ?? 'fr';

        if (! in_array($locale, self::SUPPORTED, true)) {
            $locale = 'fr';
        }

        // Remember the language detected on the first page, so the whole visit stays consistent.
        if (! $request->session()->has('locale')) {
            $request->session()->put('locale', $locale);
        }

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
