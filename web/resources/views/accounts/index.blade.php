<x-layouts.app :title="__('Mes comptes')">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ __('Mes comptes') }}</h1>
            <p class="text-muted">{{ __('Les services où vous avez un compte, peut-être oublié. Un compte que vous n’utilisez plus est un risque : supprimez-le.') }}</p>
        </div>
        <a href="{{ route('assets.index') }}#usernames" class="btn-secondary">{{ __('Ajouter un nom d’utilisateur') }}</a>
    </div>

    @if ($usernames->isEmpty())
        <section class="card mb-6">
            <p class="text-ink">{{ __('Ajoutez votre nom d’utilisateur habituel : nous cherchons les profils publics qui portent ce nom sur une trentaine de services (GitHub, Reddit, Steam, Mastodon…). Rien n’est envoyé à ces services en votre nom.') }}</p>
        </section>
    @endif

    @foreach ($accounts as $category => $items)
        <section class="card mb-6 p-0">
            <h2 class="border-b border-line px-6 py-3 font-semibold">{{ __('category_'.$category) }}</h2>
            <ul class="divide-y divide-line">
                @foreach ($items as $f)
                    <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                        <div class="min-w-0 flex-1">
                            <p @class(['font-medium', 'text-faint line-through' => ! $f->status->isOpen()])>{{ $f->evidence['site'] ?? '?' }}</p>
                            <p class="text-sm text-muted">
                                {{ $f->asset->display_value }} · {{ $f->status->label() }}
                                @if (! empty($f->evidence['profile_url'])) · <a href="{{ $f->evidence['profile_url'] }}" class="btn-link" rel="noopener noreferrer nofollow" target="_blank">{{ __('voir le profil') }}</a>@endif
                            </p>
                        </div>
                        @if ($f->status->isOpen())
                            @if (! empty($f->evidence['delete_url']))
                                <a href="{{ $f->evidence['delete_url'] }}" class="btn-secondary" rel="noopener noreferrer nofollow" target="_blank">{{ __('Supprimer sur le site') }}</a>
                            @endif
                            <a href="{{ route('findings.show', $f) }}" class="btn-link">{{ __('Détail') }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    @if ($fromBreaches->isNotEmpty())
        <section class="card mb-6 p-0">
            <h2 class="border-b border-line px-6 py-3 font-semibold">{{ __('Comptes révélés par des fuites') }}</h2>
            <p class="px-6 pt-3 text-sm text-muted">{{ __('Si votre adresse est dans une fuite, vous aviez un compte sur ce service. Fermez-le si vous ne l’utilisez plus, sinon changez son mot de passe.') }}</p>
            <ul class="divide-y divide-line">
                @foreach ($fromBreaches as $b)
                    <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ $b['service'] }}</p>
                            <p class="text-sm text-muted">{{ $b['address'] }}@if ($b['domain']) · {{ $b['domain'] }}@endif</p>
                        </div>
                        <a href="{{ route('findings.show', $b['finding']) }}" class="btn-link">{{ __('Détail') }}</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <details class="card text-sm">
        <summary class="cursor-pointer font-semibold">{{ __('Le service ne propose pas de suppression ? Modèle de demande d’effacement (RGPD)') }}</summary>
        <div class="mt-4 whitespace-pre-line rounded-lg bg-surface-muted p-4 font-mono text-xs">{{ __("Objet : Demande d'effacement de mes données (article 17 du RGPD)\n\nMadame, Monsieur,\n\nJe vous demande de supprimer mon compte [nom d'utilisateur ou email] ainsi que l'ensemble des données personnelles me concernant, conformément à l'article 17 du Règlement général sur la protection des données.\n\nMerci de me confirmer l'effacement dans un délai d'un mois, comme le prévoit l'article 12.\n\nCordialement,\n[Nom]") }}</div>
        <p class="mt-3 text-muted">{{ __('Envoyez-le à l’adresse « privacy », « dpo » ou « support » indiquée dans la politique de confidentialité du service.') }}</p>
    </details>
</x-layouts.app>
