<x-layouts.app :title="__('Suppression RGPD')">
    @php($statusClass = fn ($s) => match ($s->value) {
        'completed' => 'bg-emerald-100 text-emerald-700',
        'refused', 'no_answer' => 'bg-red-100 text-red-700',
        'sent', 'acknowledged', 'needs_info' => 'bg-blue-100 text-blue-700',
        default => 'bg-surface-muted text-muted',
    })

    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('Suppression de vos données') }}</h1>
        <p class="text-sm text-muted">{{ __('Nous envoyons les demandes légales et suivons chacune jusqu’à l’effacement. La plupart des réponses arrivent sous 30 jours, parfois jusqu’à 3 mois.') }}</p>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">{{ session('status') }}</div>
    @endif

    @unless ($mandate)
        <div class="card mb-6 border-brand-200">
            <h2 class="mb-1 font-semibold">{{ __('Signez d’abord le mandat') }}</h2>
            <p class="mb-4 text-sm text-muted">{{ __('Nous ne pouvons rien envoyer en votre nom sans votre autorisation écrite.') }}</p>
            <a href="{{ route('removal.mandate') }}" class="btn-primary inline-block">{{ __('Signer le mandat') }}</a>
        </div>
    @endunless

    {{-- Tracker KPIs --}}
    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="card"><div class="text-xs text-muted">{{ __('Demandes') }}</div><div class="text-2xl font-bold tabular">{{ $counts['total'] }}</div></div>
        <div class="card"><div class="text-xs text-muted">{{ __('En cours') }}</div><div class="text-2xl font-bold tabular">{{ $counts['pending'] }}</div></div>
        <div class="card"><div class="text-xs text-muted">{{ __('Terminées') }}</div><div class="text-2xl font-bold tabular">{{ $counts['completed'] }}</div></div>
        <div class="card"><div class="text-xs text-muted">{{ __('Délai médian') }}</div><div class="text-2xl font-bold tabular">{{ $counts['medianDays'] !== null ? $counts['medianDays'].' '.__('j') : '—' }}</div></div>
    </div>

    @if ($mandate)
        <div class="grid gap-6 lg:grid-cols-2">
            {{-- New request against a catalog broker --}}
            <form method="POST" action="{{ route('removal.store') }}" class="card space-y-3">
                @csrf
                <h2 class="font-semibold">{{ __('Lancer une demande') }}</h2>
                <div>
                    <label for="data_broker_id" class="label">{{ __('Courtier de données') }}</label>
                    <select id="data_broker_id" name="data_broker_id" class="input" required>
                        @foreach ($brokers as $broker)
                            <option value="{{ $broker->id }}">{{ $broker->name }} @if($broker->country)({{ $broker->country }})@endif</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="type" class="label">{{ __('Type de demande') }}</label>
                    <select id="type" name="type" class="input">
                        <option value="erasure">{{ __('Demande d’effacement') }}</option>
                        <option value="access">{{ __('Demande d’accès') }}</option>
                        <option value="objection">{{ __('Opposition au marketing') }}</option>
                    </select>
                </div>
                <button class="btn-primary">{{ __('Créer la demande') }}</button>
            </form>

            {{-- Account cleanup from footprint findings --}}
            <div class="card">
                <h2 class="mb-3 font-semibold">{{ __('Comptes à supprimer') }}</h2>
                @forelse ($eligibleFindings as $finding)
                    <div class="flex items-center justify-between gap-3 border-t border-line py-2 first:border-t-0">
                        <span class="min-w-0 truncate text-sm">{{ $finding->localizedTitle() }}</span>
                        <form method="POST" action="{{ route('removal.store') }}" class="shrink-0">
                            @csrf
                            <input type="hidden" name="finding_id" value="{{ $finding->id }}">
                            <input type="hidden" name="type" value="erasure">
                            <button class="btn-secondary text-xs">{{ __('Envoyer au moteur') }}</button>
                        </form>
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('Aucun compte public en attente.') }}</p>
                @endforelse
            </div>
        </div>
    @endif

    {{-- Google delisting --}}
    @if ($mandate)
        <form method="POST" action="{{ route('removal.google') }}" class="card mt-6 space-y-3">
            @csrf
            <h2 class="font-semibold">{{ __('Déréférencer une page Google') }}</h2>
            <p class="text-sm text-muted">{{ __('Faites disparaître des résultats de recherche une page qui parle de vous ou expose vos coordonnées.') }}</p>
            <div class="flex flex-col gap-3 sm:flex-row">
                <input type="url" name="url" class="input flex-1" placeholder="https://exemple.com/page-qui-me-concerne" required>
                <select name="kind" class="input sm:w-64">
                    <option value="rtbf">{{ __('Page portant atteinte à ma vie privée') }}</option>
                    <option value="personal_info">{{ __('Coordonnées personnelles exposées') }}</option>
                </select>
                <button class="btn-primary shrink-0">{{ __('Créer') }}</button>
            </div>
        </form>
    @endif

    {{-- Broker scanner: search people-search sites for the user's identity (personal only) --}}
    @if ($mandate && ! $isOrg)
        <div class="card mt-6">
            <div class="mb-3 flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold">{{ __('Vos données chez les courtiers') }}</h2>
                    <p class="text-sm text-muted">{{ __('Nous cherchons votre nom sur les sites d’annuaire. Confirmez ce qui est vous, puis envoyez l’effacement.') }}</p>
                </div>
                <form method="POST" action="{{ route('removal.brokers.scan') }}" class="shrink-0">
                    @csrf
                    <button class="btn-secondary" @disabled(! $canScanBrokers)>{{ __('Rechercher') }}</button>
                </form>
            </div>
            @unless ($canScanBrokers)
                <p class="mb-3 text-sm text-amber-700">{{ __('Complétez votre nom dans le profil d’identité pour lancer la recherche.') }}</p>
            @endunless

            @forelse ($listings as $listing)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line py-3 first:border-t-0">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="truncate font-medium">{{ $listing->broker->name }}</span>
                            <x-confidence :level="$listing->confidence" />
                        </div>
                        @if ($listing->result_url)
                            <a href="{{ $listing->result_url }}" target="_blank" rel="noopener nofollow" class="text-xs text-brand-700 hover:underline">{{ __('Vérifier sur le site') }}</a>
                        @endif
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        @if ($listing->status === 'confirmed')
                            <form method="POST" action="{{ route('removal.store') }}">
                                @csrf
                                <input type="hidden" name="data_broker_id" value="{{ $listing->data_broker_id }}">
                                <input type="hidden" name="type" value="erasure">
                                <button class="btn-primary text-xs">{{ __('Demander l’effacement') }}</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('removal.brokers.confirm', $listing) }}">
                                @csrf
                                <button class="btn-secondary text-xs">{{ __('C’est moi') }}</button>
                            </form>
                            <form method="POST" action="{{ route('removal.brokers.confirm', $listing) }}">
                                @csrf
                                <input type="hidden" name="dismiss" value="1">
                                <button class="btn-link text-xs">{{ __('Pas moi') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('Aucun résultat pour l’instant. Lancez une recherche.') }}</p>
            @endforelse
        </div>
    @endif

    {{-- Request list --}}
    <h2 class="mb-3 mt-8 font-semibold">{{ __('Vos demandes') }}</h2>
    @forelse ($requests as $req)
        <a href="{{ route('removal.show', $req) }}" class="card mb-2 flex items-center justify-between gap-4 hover:border-line-strong">
            <div class="min-w-0">
                <div class="truncate font-medium">{{ $req->target_name }}</div>
                <div class="text-xs text-muted">{{ $req->type->label() }}@if ($req->next_action_at) · {{ __('Prochaine action le :date', ['date' => $req->next_action_at->isoFormat('LL')]) }}@endif</div>
            </div>
            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium {{ $statusClass($req->status) }}">{{ $req->status->label() }}</span>
        </a>
    @empty
        <p class="text-sm text-muted">{{ __('Aucune demande pour l’instant.') }}</p>
    @endforelse
</x-layouts.app>
