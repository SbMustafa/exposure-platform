<?php

namespace App\Providers;

use App\Listeners\SecurityEventSubscriber;
use App\Services\Breach\BreachSource;
use App\Services\Breach\FakeBreachSource;
use App\Services\Breach\HibpClient;
use App\Services\Breach\LeakCheckPublicSource;
use App\Services\Password\FakeLeakedPasswordSource;
use App\Services\Password\LeakCheckClient;
use App\Services\Password\LeakedPasswordSource;
use App\Services\Stealer\FakeStealerSource;
use App\Services\Stealer\HudsonRockClient;
use App\Services\Stealer\StealerSource;
use App\View\Composers\NavigationComposer;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LeakedPasswordSource::class, fn () => config('providers.leaked_passwords.driver') === 'leakcheck' && config('providers.leaked_passwords.leakcheck_key')
            ? new LeakCheckClient(config('providers.leaked_passwords.leakcheck_key'), config('providers.hibp.user_agent'))
            : new FakeLeakedPasswordSource);
        $this->app->singleton(StealerSource::class, fn () => config('providers.stealer.driver') === 'hudsonrock'
            ? new HudsonRockClient(config('providers.stealer.base_url'), config('providers.stealer.api_key'), config('providers.hibp.user_agent'))
            : new FakeStealerSource);

        $this->app->singleton(BreachSource::class, function () {
            $hibp = config('providers.hibp');

            return match (config('providers.breach.driver')) {
                'leakcheck' => new LeakCheckPublicSource($hibp['user_agent']),
                'hibp' => new HibpClient($hibp['api_key'], $hibp['base_url'], $hibp['user_agent']),
                default => new FakeBreachSource,
            };
        });
    }

    public function boot(): void
    {
        View::composer('components.layouts.app', NavigationComposer::class);
        Event::subscribe(SecurityEventSubscriber::class);

        // 12 characters minimum, no composition rules, and refused if it appears in a known leak
        // (Pwned Passwords, k-anonymity: only 5 characters of the SHA-1 hash leave the server).
        Password::defaults(fn () => Password::min(12)->max(128)->uncompromised());

        // Shared quota for the breach provider across every worker.
        RateLimiter::for('breach-provider', fn () => Limit::perMinute(
            app(BreachSource::class)->isSimulated() ? 600 : (int) config('providers.hibp.rpm')
        ));
        // Reflects the real breach source in the interface (demo banner, dashboard flag).
        View::share('demoMode', app(BreachSource::class)->isSimulated());

        RateLimiter::for('free-scan', fn (Request $request) => [
            Limit::perDay(config('security.free_scan_per_ip_per_day'))->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));

        VerifyEmail::toMailUsing(fn (object $notifiable, string $url) => (new MailMessage)
            ->subject(__('Confirmez votre adresse email'))
            ->greeting(__('Bienvenue,'))
            ->line(__('Confirmez votre adresse pour activer votre compte. Une fois confirmée, elle devient votre premier élément surveillé et une première analyse démarre.'))
            ->action(__('Confirmer mon adresse'), $url)
            ->line(__('Si vous n’avez pas créé de compte, ignorez cet email.')));

        ResetPassword::toMailUsing(fn (object $notifiable, string $token) => (new MailMessage)
            ->subject(__('Réinitialisation de votre mot de passe'))
            ->line(__('Vous avez demandé à réinitialiser votre mot de passe. Ce lien est valable 30 minutes et ne fonctionne qu’une fois.'))
            ->action(__('Choisir un nouveau mot de passe'), route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]))
            ->line(__('Si vous n’êtes pas à l’origine de cette demande, ignorez cet email : votre mot de passe ne change pas.')));
    }
}
