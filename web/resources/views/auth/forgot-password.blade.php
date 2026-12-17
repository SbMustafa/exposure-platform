<x-layouts.guest title="{{ __('Mot de passe oublié') }}">
    <h1 class="mb-2 text-xl font-bold">{{ __('Mot de passe oublié') }}</h1>
    <p class="mb-6 text-sm text-muted">{{ __('Saisissez votre email. Si un compte existe, vous recevrez un lien valable 30 minutes.') }}</p>
    @if (session('status'))
        {{-- Same message whether or not the account exists. --}}
    @endif
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <x-field name="email" :label="__('Email')" type="email" autocomplete="email" required autofocus />
        <button class="btn-primary w-full">{{ __('Envoyer le lien') }}</button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="btn-link">{{ __('Retour à la connexion') }}</a></p>
</x-layouts.guest>
