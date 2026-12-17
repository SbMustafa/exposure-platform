<x-layouts.guest title="{{ __('Confirmez votre email') }}">
    <h1 class="mb-2 text-xl font-bold">{{ __('Confirmez votre adresse email') }}</h1>
    <p class="mb-6 text-sm text-muted">{{ __('Nous vous avons envoyé un lien de confirmation. Aucune analyse ne démarre avant cette confirmation : c’est ce qui prouve que l’adresse est bien la vôtre.') }}</p>
    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button class="btn-primary w-full">{{ __('Renvoyer le lien') }}</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf
        <button class="btn-link">{{ __('Se déconnecter') }}</button>
    </form>
</x-layouts.guest>
