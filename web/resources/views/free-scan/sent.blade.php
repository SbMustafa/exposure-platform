<x-layouts.public title="{{ __('Vérifiez votre boîte mail') }}">
    <div class="mx-auto max-w-xl px-4 py-24 text-center">
        <h1 class="text-3xl font-bold">{{ __('Vérifiez votre boîte mail') }}</h1>
        <p class="mt-4 text-muted">
            {{ __('Si l’adresse saisie est valide, les résultats lui sont envoyés dans quelques minutes. Pour protéger la vie privée de chacun, ils ne s’affichent jamais sur cette page.') }}
        </p>
        <p class="mt-4 text-sm text-muted">{{ __('Rien reçu ? Regardez dans les indésirables. Une même adresse ne peut être analysée qu’une fois par jour.') }}</p>
        <a href="{{ route('home') }}" class="btn-secondary mt-8">{{ __('Retour à l’accueil') }}</a>
    </div>
</x-layouts.public>
