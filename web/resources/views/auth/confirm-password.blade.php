<x-layouts.guest title="{{ __('Confirmez votre identité') }}">
    <h1 class="mb-2 text-xl font-bold">{{ __('Confirmez votre identité') }}</h1>
    <p class="mb-6 text-sm text-muted">{{ __('Cette section est sensible. Saisissez à nouveau votre mot de passe.') }}</p>
    <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-4">
        @csrf
        <x-field name="password" :label="__('Mot de passe')" type="password" autocomplete="current-password" required autofocus />
        <button class="btn-primary w-full">{{ __('Confirmer') }}</button>
    </form>
</x-layouts.guest>
