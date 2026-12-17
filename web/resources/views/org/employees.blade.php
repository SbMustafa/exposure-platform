<x-layouts.app :title="__('Salariés')">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ __('Adresses des salariés') }}</h1>
            <p class="text-muted">{{ __(':count / :limit adresses surveillées sur vos domaines vérifiés.', ['count' => $employees->count(), 'limit' => $limit]) }}</p>
        </div>
        <a href="{{ route('org.employees.notice') }}" class="btn-secondary">{{ __('Notice d’information à envoyer aux salariés') }}</a>
    </div>

    <div class="mb-6 rounded-lg bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">
        {{ __('Obligation légale : informez les salariés avant de surveiller leur adresse (et consultez le CSE s’il existe). Les administrateurs ne voient jamais les données ayant fuité : seulement qu’une fuite existe et si elle est traitée.') }}
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-0 lg:col-span-2">
            <ul class="divide-y divide-line">
                @forelse ($employees as $e)
                    <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ $e->label ?: $e->display_value }}</p>
                            <p class="text-sm text-muted">{{ $e->label ? $e->display_value.' · ' : '' }}{{ trans_choice(':count problème ouvert|:count problèmes ouverts', $e->open_findings_count) }}</p>
                        </div>
                        @if ($canManage)
                            <form method="POST" action="{{ route('org.employees.offboard', $e) }}" data-confirm="{{ __('Arrêter la surveillance de cette adresse ? Ses résultats seront supprimés dans 30 jours.') }}">
                                @csrf <button class="btn-link text-red-600">{{ __('Départ') }}</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="px-6 py-10 text-center text-muted">{{ __('Aucune adresse pour l’instant.') }}</li>
                @endforelse
            </ul>
            @if ($offboarded->isNotEmpty())
                <p class="border-t border-line px-6 py-3 text-xs text-muted">{{ trans_choice(':count adresse en cours de suppression (départ).|:count adresses en cours de suppression (départ).', $offboarded->count()) }}</p>
            @endif
        </section>

        @if ($canManage)
            <div class="space-y-6">
                <section class="card">
                    <h2 class="mb-2 font-semibold">{{ __('Ajouter des adresses') }}</h2>
                    @if ($domains === [])
                        <p class="text-sm text-muted">{{ __('Vérifiez d’abord au moins un domaine de l’organisation.') }} <a href="{{ route('assets.index') }}" class="btn-link">{{ __('Domaines') }}</a></p>
                    @else
                        <p class="mb-3 text-sm text-muted">{{ __('Une adresse par ligne, éventuellement suivie de « ;Nom ». Seules les adresses en :domains sont acceptées.', ['domains' => implode(', ', array_map(fn ($d) => '@'.$d, $domains))]) }}</p>
                        <form method="POST" action="{{ route('org.employees.import') }}" class="space-y-3">
                            @csrf
                            <textarea name="emails" rows="6" class="input font-mono text-xs" placeholder="marie.dupont@{{ $domains[0] }};Marie Dupont" required>{{ old('emails') }}</textarea>
                            @error('emails')<p class="error">{{ $message }}</p>@enderror
                            <button class="btn-primary w-full">{{ __('Importer') }}</button>
                        </form>
                        <form method="POST" action="{{ route('org.employees.from-breaches') }}" class="mt-3">
                            @csrf
                            <button class="btn-secondary w-full">{{ __('Ajouter les adresses trouvées dans des fuites') }}</button>
                        </form>
                    @endif
                </section>
                <p class="text-xs text-muted">{{ __('Bientôt : synchronisation avec Microsoft Entra ID et Google Workspace.') }}</p>
            </div>
        @endif
    </div>
</x-layouts.app>
