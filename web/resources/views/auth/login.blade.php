<x-layouts.guest title="Connexion">
    <h1 class="mb-6 text-xl font-bold">{{ __('Connexion') }}</h1>
    <form method="POST" action="{{ route('login') }}" class="space-y-4" @if ($captcha) data-pow @endif>
        @csrf
        @if ($captcha)
            <input type="hidden" name="pow">
            <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">{{ __('Plusieurs échecs de connexion : une vérification anti-robot automatique s’ajoute (une seconde environ).') }}</p>
        @endif
        <x-field name="email" :label="__('Email')" type="email" autocomplete="email webauthn" required autofocus />
        <x-field name="password" :label="__('Mot de passe')" type="password" autocomplete="current-password" required />
        <label class="flex items-center gap-2 text-sm text-muted">
            <input type="checkbox" name="remember" class="rounded border-line-strong"> {{ __('Rester connecté sur cet appareil') }}
        </label>
        <button class="btn-primary w-full">{{ __('Se connecter') }}</button>
    </form>

    <div class="my-6 flex items-center gap-3 text-xs text-faint"><span class="h-px flex-1 bg-line-strong"></span>{{ __('ou') }}<span class="h-px flex-1 bg-line-strong"></span></div>
    <button type="button" class="btn-secondary w-full" data-passkey-login data-error="#passkey-error" data-redirect="{{ route('dashboard') }}">
        {{ __('Se connecter avec une passkey') }}
    </button>
    <p id="passkey-error" class="error" hidden></p>

    <div class="mt-6 flex justify-between text-sm">
        <a href="{{ route('password.request') }}" class="btn-link">{{ __('Mot de passe oublié ?') }}</a>
        <a href="{{ route('register') }}" class="btn-link">{{ __('Créer un compte') }}</a>
    </div>
</x-layouts.guest>
