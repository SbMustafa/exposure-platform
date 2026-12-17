<x-layouts.app :title="__('Ma fiche d’exposition')">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('Ma fiche d’exposition') }}</h1>
        <p class="text-muted">{{ __('Tout ce que nous avons trouvé sur vous, à partir de vos adresses, numéros et noms d’utilisateur vérifiés.') }}</p>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card">
            <h2 class="mb-3 font-semibold">{{ __('Mon profil') }}</h2>
            @php($id = $identity)
            @if ($id)
                <dl class="space-y-1 text-sm">
                    @if (! empty($id['first_name']) || ! empty($id['last_name']))<div><dt class="inline text-muted">{{ __('Nom') }} :</dt> <dd class="inline">{{ trim(($id['first_name'] ?? '').' '.($id['last_name'] ?? '')) }}</dd></div>@endif
                    @if (! empty($id['birth_year']))<div><dt class="inline text-muted">{{ __('Année de naissance') }} :</dt> <dd class="inline">{{ $id['birth_year'] }}</dd></div>@endif
                    @if (! empty($id['city']))<div><dt class="inline text-muted">{{ __('Ville') }} :</dt> <dd class="inline">{{ $id['city'] }}</dd></div>@endif
                </dl>
            @else
                <p class="text-sm text-muted">{{ __('Complétez votre profil pour mieux reconnaître ce qui vous concerne.') }}</p>
            @endif
            <a href="{{ route('settings.preferences') }}#identite" class="btn-link mt-3 inline-block">{{ __('Modifier mon profil') }}</a>
        </section>

        <section class="card lg:col-span-2">
            <h2 class="mb-4 font-semibold">{{ __('En résumé') }}</h2>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div><p class="text-2xl font-bold grade-{{ $score?->grade }}">{{ $score?->grade ?? '—' }}</p><p class="text-xs text-muted">{{ __('Note') }}</p></div>
                <div><p class="text-2xl font-bold">{{ $breachCount }}</p><p class="text-xs text-muted">{{ __('Fuites') }}</p></div>
                <div><p @class(['text-2xl font-bold', 'text-red-600' => $stealerCount > 0])>{{ $stealerCount }}</p><p class="text-xs text-muted">{{ __('Logiciels espions') }}</p></div>
                <div><p class="text-2xl font-bold">{{ $accountCount }}</p><p class="text-xs text-muted">{{ __('Comptes') }}</p></div>
            </div>
        </section>

        <section class="card lg:col-span-2">
            <h2 class="mb-1 font-semibold">{{ __('Vos données qui circulent') }}</h2>
            <p class="mb-4 text-sm text-muted">{{ __('Types de données retrouvés dans des fuites liées à vos identifiants.') }}</p>
            @forelse ($exposedData as $d)
                <div class="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-t-0">
                    <span @class(['badge', 'bg-red-50 text-red-700 ring-1 ring-red-200' => $d['sensitive'], 'bg-surface-muted text-ink' => ! $d['sensitive']])>{{ $d['label'] }}</span>
                    <span class="flex-1 text-sm text-muted">{{ __('via') }} {{ implode(', ', array_slice($d['assets'], 0, 4)) }}</span>
                </div>
            @empty
                <p class="py-4 text-center text-muted">{{ __('Aucune donnée exposée trouvée. Nous continuons de surveiller.') }}</p>
            @endforelse
            @unless ($hasPaidProvider)
                <p class="mt-4 text-xs text-muted">{{ __('La source gratuite indique les types de données exposées, pas leur contenu exact (ex. l’adresse elle-même). Le contenu nécessite un fournisseur payant.') }}</p>
            @endunless
        </section>

        <section class="card">
            <h2 class="mb-3 font-semibold">{{ __('Identifiants surveillés') }}</h2>
            <ul class="space-y-2 text-sm">
                @foreach ($assets as $a)
                    <li class="flex items-center gap-2">
                        <x-icon :name="match ($a->type->value) { 'phone' => 'at', 'username' => 'eye', default => 'mail' }" class="h-4 w-4 text-faint" />
                        <a href="{{ route('assets.show', $a) }}" class="hover:underline">{{ $a->display_value }}</a>
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('assets.index') }}" class="btn-link mt-3 inline-block">{{ __('Ajouter un identifiant') }}</a>
        </section>
    </div>
</x-layouts.app>
