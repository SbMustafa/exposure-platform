<x-layouts.public title="{{ __('Tester un mot de passe') }}">
    <div class="mx-auto max-w-xl px-4 py-16">
        <h1 class="text-3xl font-bold">{{ __('Ce mot de passe a-t-il fuité ?') }}</h1>
        <p class="mt-4 text-muted">
            {{ __('Votre mot de passe ne quitte jamais votre navigateur. Il est transformé en empreinte (SHA-1), et seuls les 5 premiers caractères de cette empreinte sont envoyés au service Pwned Passwords. Nous ne recevons rien.') }}
        </p>
        <form class="card mt-8 space-y-4" data-password-check data-result="#password-result" autocomplete="off">
            <label for="pw" class="label">{{ __('Mot de passe à tester') }}</label>
            <input id="pw" type="password" class="input" autocomplete="off" required>
            <button class="btn-primary w-full">{{ __('Tester') }}</button>
            <div id="password-result" hidden aria-live="polite"></div>
        </form>
    </div>
</x-layouts.public>
