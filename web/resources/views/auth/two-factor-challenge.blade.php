<x-layouts.guest title="{{ __('Double authentification') }}">
    <h1 class="mb-2 text-xl font-bold">{{ __('Double authentification') }}</h1>
    <p class="mb-6 text-sm text-muted">{{ __('Saisissez le code à 6 chiffres affiché par votre application d’authentification.') }}</p>
    <form method="POST" action="{{ route('two-factor.login.store') }}" class="space-y-4">
        @csrf
        <x-field name="code" :label="__('Code')" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="6" autofocus />
        <button class="btn-primary w-full">{{ __('Valider') }}</button>
    </form>
    <details class="mt-6 text-sm">
        <summary class="cursor-pointer text-brand-600">{{ __('Utiliser un code de secours') }}</summary>
        <form method="POST" action="{{ route('two-factor.login.store') }}" class="mt-4 space-y-4">
            @csrf
            <x-field name="recovery_code" :label="__('Code de secours')" autocomplete="off" />
            <button class="btn-secondary w-full">{{ __('Valider') }}</button>
        </form>
    </details>
</x-layouts.guest>
