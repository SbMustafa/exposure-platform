<?php

use App\Http\Middleware\AuthAbuseProtection;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class, AuthAbuseProtection::class, SetLocale::class, ResolveWorkspace::class]);
        // Stripe calls the webhook without a session or CSRF token: it is authenticated by its signature.
        $middleware->validateCsrfTokens(except: ['stripe/webhook']);
        // Theme cookie is set in plain text by the no-flash script, so it must not be encrypted.
        $middleware->encryptCookies(except: ['theme']);
        $middleware->alias(['staff' => EnsureStaff::class]);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/tableau-de-bord');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
