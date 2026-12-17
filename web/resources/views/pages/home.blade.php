<x-layouts.public title="{{ __('Vos données sont-elles exposées ?') }}">
    <section class="bg-gradient-to-b from-brand-50 to-bg">
        <div class="mx-auto max-w-3xl px-4 py-20 text-center">
            <h1 class="text-4xl font-bold tracking-tight text-ink sm:text-5xl">{{ __('Vos données traînent-elles sur Internet ?') }}</h1>
            <p class="mx-auto mt-6 max-w-2xl text-lg text-muted">
                {{ __('Nous cherchons votre adresse dans les fuites de données, classons ce qui compte vraiment, et vous guidons pas à pas pour corriger chaque problème.') }}
            </p>

            <form method="POST" action="{{ route('free-scan.store') }}" data-pow data-pow-label="{{ __('Analyse…') }}" class="mx-auto mt-10 flex max-w-xl flex-col gap-3 sm:flex-row">
                @csrf
                <input type="hidden" name="pow">
                <label for="email" class="sr-only">{{ __('Votre adresse email') }}</label>
                <input id="email" name="email" type="email" required autocomplete="email" placeholder="{{ __('vous@exemple.fr') }}"
                       value="{{ old('email') }}" class="input flex-1 py-3 text-base">
                {{-- Honeypot: hidden from humans, filled by bots. --}}
                <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
                <button class="btn-primary px-6 py-3 text-base">{{ __('Analyser gratuitement') }}</button>
            </form>
            @error('email')<p class="error">{{ $message }}</p>@enderror
            <p class="mt-4 text-sm text-muted">
                {{ __('Sans compte ni carte bancaire. Les résultats sont envoyés') }} <strong>{{ __('uniquement') }}</strong> {{ __('à l’adresse analysée : personne ne peut voir les fuites de quelqu’un d’autre.') }}
            </p>

            <div class="mx-auto mt-12 max-w-xl rounded-xl border border-line-strong bg-surface p-5 text-left">
                <p class="font-semibold text-ink">{{ __('Une entreprise ? Analysez votre domaine') }}</p>
                <p class="mt-1 text-sm text-muted">{{ __('Note de sécurité email et nombre de problèmes détectés, à partir de données publiques uniquement.') }}</p>
                <form method="POST" action="{{ route('free-scan.domain.store') }}" data-pow data-pow-label="{{ __('Analyse…') }}" class="mt-4 flex flex-col gap-3 sm:flex-row">
                    @csrf
                    <input type="hidden" name="pow">
                    <label for="domain" class="sr-only">{{ __('Domaine') }}</label>
                    <input id="domain" name="domain" required placeholder="exemple.fr" value="{{ old('domain') }}" class="input flex-1" autocomplete="url">
                    <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
                    <button class="btn-secondary">{{ __('Analyser le domaine') }}</button>
                </form>
                @error('domain')<p class="error">{{ $message }}</p>@enderror
            </div>
        </div>
    </section>

    <section class="mx-auto grid max-w-6xl gap-6 px-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['Détecter', 'Fuites de données, mots de passe compromis, publications sur des sites de partage.'],
            ['Classer', 'Chaque problème reçoit une gravité, et vous obtenez une note globale de A à F.'],
            ['Corriger', 'Un plan d’action étape par étape, en commençant par ce qui protège le plus.'],
            ['Surveiller', 'Nouvelle analyse chaque jour, et une alerte dès qu’une nouvelle fuite vous concerne.'],
        ] as [$title, $text])
            <div class="card">
                <h2 class="font-semibold text-ink">{{ __($title) }}</h2>
                <p class="mt-2 text-sm text-muted">{{ __($text) }}</p>
            </div>
        @endforeach
    </section>
</x-layouts.public>
