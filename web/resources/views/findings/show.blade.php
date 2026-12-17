<x-layouts.app :title="$finding->localizedTitle()">
    <a href="{{ route('findings.index') }}" class="btn-link">{{ __('← Tous les résultats') }}</a>

    <div class="mt-4 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <x-severity :severity="$finding->severity" />
                    <span class="badge bg-surface-muted text-ink">{{ $finding->status->label() }}</span>
                    @if ($finding->came_back)<span class="badge bg-red-50 text-red-700 ring-1 ring-red-200">{{ __('Revenu') }}</span>@endif
                    @if ($finding->is_simulated)<span class="badge bg-amber-50 text-amber-800 ring-1 ring-amber-200">{{ __('Simulation') }}</span>@endif
                    @if ($finding->module === 'footprint' && $finding->status->isOpen())<x-confidence :level="$finding->evidence['confidence'] ?? 'unknown'" />@endif
                </div>
                <h1 class="text-xl font-bold">{{ $finding->localizedTitle() }}</h1>
                <p class="mt-3 text-ink">{{ $finding->localizedSummary() }}</p>
            </section>

            <section class="card">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-lg font-semibold">{{ __('Que faire ?') }}</h2>
                    <a href="{{ route('findings.show', [$finding, 'technique' => $technical ? 0 : 1]) }}" class="btn-link">
                        {{ $technical ? __('Explication simple') : __('Détails techniques') }}
                    </a>
                </div>
                <ol class="space-y-3">
                    @foreach ($steps as $i => $step)
                        @php($isDone = in_array($step['key'], $done, true))
                        <li @class(['rounded-lg border p-4', 'border-emerald-200 bg-emerald-50' => $isDone, 'border-line-strong' => ! $isDone])>
                            <div class="flex items-start gap-3">
                                <form method="POST" action="{{ route('findings.steps', $finding) }}">
                                    @csrf
                                    <input type="hidden" name="step" value="{{ $step['key'] }}">
                                    <button @class(['mt-0.5 flex h-6 w-6 items-center justify-center rounded-full border text-xs font-bold', 'border-emerald-500 bg-emerald-500 text-white' => $isDone, 'border-line-strong text-muted hover:border-brand-500' => ! $isDone])
                                            aria-label="{{ $isDone ? __('Marquer comme non fait') : __('Marquer comme fait') }}">
                                        {{ $isDone ? '✓' : $i + 1 }}
                                    </button>
                                </form>
                                <div class="flex-1">
                                    <p @class(['font-medium', 'text-muted line-through' => $isDone])>{{ $step['title'] }}</p>
                                    <p class="mt-1 text-sm text-muted">{{ $step['why'] }}</p>
                                </div>
                                <span class="shrink-0 text-xs text-faint">{{ $step['minutes'] }} min</span>
                            </div>
                        </li>
                    @endforeach
                </ol>

                @php($e = $finding->evidence ?? [])
                @if (! empty($e['delete_url']) || ! empty($e['profile_url']))
                    <div class="mt-6 flex flex-wrap gap-3">
                        @if (! empty($e['delete_url']))<a href="{{ $e['delete_url'] }}" class="btn-primary" rel="noopener noreferrer nofollow" target="_blank">{{ __('Supprimer le compte sur :site', ['site' => $e['site'] ?? '']) }}</a>@endif
                        @if (! empty($e['profile_url']))<a href="{{ $e['profile_url'] }}" class="btn-secondary" rel="noopener noreferrer nofollow" target="_blank">{{ __('Voir le profil public') }}</a>@endif
                        @if (empty($e['delete_url']))<a href="{{ route('accounts.index') }}" class="btn-link self-center">{{ __('Pas de suppression en ligne : modèle de demande RGPD') }}</a>@endif
                    </div>
                @endif
                @if (! empty($e['suggested_record']) || ! empty($e['suggested_header']))
                    <div class="mt-6 rounded-lg border border-brand-100 bg-brand-50 p-4 text-sm">
                        @if (! empty($e['suggested_record']))
                            <p class="font-semibold text-brand-900">{{ __('Enregistrement DNS à publier') }}</p>
                            <dl class="mt-2 space-y-1">
                                <div><dt class="inline text-muted">{{ __('Type') }} :</dt> <dd class="inline font-mono">TXT</dd></div>
                                @if (! empty($e['record_name']))<div><dt class="inline text-muted">{{ __('Nom') }} :</dt> <dd class="inline font-mono">{{ $e['record_name'] }}</dd></div>@endif
                                <div><dt class="text-muted">{{ __('Valeur') }} :</dt><dd class="mt-1 break-all rounded bg-surface p-2 font-mono">{{ $e['suggested_record'] }}</dd></div>
                            </dl>
                            @if (! empty($e['current_record']))
                                <p class="mt-2 text-muted">{{ __('Actuellement :') }} <span class="break-all font-mono">{{ $e['current_record'] }}</span></p>
                            @endif
                        @else
                            <p class="font-semibold text-brand-900">{{ __('En-tête à ajouter') }}</p>
                            <p class="mt-2 break-all rounded bg-surface p-2 font-mono">{{ $e['suggested_header'] }}</p>
                        @endif
                    </div>
                @endif

                @if ($technical)
                    <dl class="mt-6 grid grid-cols-1 gap-x-6 gap-y-2 rounded-lg bg-surface-muted p-4 text-sm sm:grid-cols-2">
                        <div><dt class="text-muted">{{ __('Source') }}</dt><dd>{{ $finding->source }}</dd></div>
                        <div><dt class="text-muted">{{ __('Module') }}</dt><dd>{{ $finding->module }} / {{ $finding->type }}</dd></div>
                        <div><dt class="text-muted">{{ __('Vu la première fois') }}</dt><dd>{{ $finding->first_seen_at->locale(app()->getLocale())->isoFormat('LLL') }}</dd></div>
                        <div><dt class="text-muted">{{ __('Vu la dernière fois') }}</dt><dd>{{ $finding->last_seen_at->locale(app()->getLocale())->isoFormat('LLL') }}</dd></div>
                        @foreach (($finding->evidence ?? []) as $key => $value)
                            @continue(str_starts_with($key, '_') || in_array($key, ['description', 'suggested_record', 'current_record', 'record_name', 'suggested_header', 'data_types', 'kind', 'title'], true) || $value === null || $value === '' || $value === [])
                            <div @class(['sm:col-span-2' => is_array($value)])><dt class="text-muted">{{ $key }}</dt>
                                <dd class="break-words">
                                    @if (is_bool($value)) {{ $value ? __('oui') : __('non') }}
                                    @elseif (is_int($value) || is_float($value)) {{ is_float($value) ? $value : number_format($value, 0, ',', ' ') }}
                                    @elseif (is_array($value) && array_is_list($value) && ! is_array($value[0] ?? null)) {{ implode(', ', array_slice($value, 0, 100)) }}{{ count($value) > 100 ? ' …' : '' }}
                                    @elseif (is_array($value)) <pre class="overflow-x-auto text-xs">{{ json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                    @else {{ $value }}
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                        @if (! empty($finding->evidence['description']))
                            <div class="sm:col-span-2"><dt class="text-muted">{{ __('Description du fournisseur') }}</dt><dd>{{ $finding->evidence['description'] }}</dd></div>
                        @endif
                    </dl>
                @endif
            </section>
        </div>

        <aside class="space-y-6">
            <section class="card">
                @if (! empty($finding->data_types))
                    <h2 class="mb-3 font-semibold">{{ __('Données exposées') }}</h2>
                    <ul class="mb-4 flex flex-wrap gap-2">
                        @foreach (\App\Services\Findings\DataTypes::labels($finding->data_types) as $label)
                            <li class="badge bg-surface-muted text-ink">{{ $label }}</li>
                        @endforeach
                    </ul>
                @endif
                <p class="text-sm text-muted">{{ __('Élément :') }} {{ $finding->asset->display_value }}</p>
            </section>

            @if ($next)
                <a href="{{ route('findings.show', $next) }}" class="btn-primary w-full">{{ __('Action suivante →') }}</a>
            @endif

            <section class="card text-sm">
                @if ($finding->status->isOpen())
                    <details>
                        <summary class="cursor-pointer font-medium text-ink">{{ __('Ce n’est pas moi / je ne veux pas le traiter') }}</summary>
                        <form method="POST" action="{{ route('findings.status', $finding) }}" class="mt-4 space-y-3">
                            @csrf
                            <label class="flex items-center gap-2"><input type="radio" name="status" value="false_positive" @checked(old('status') === 'false_positive') required> {{ __('Faux positif') }}</label>
                            <label class="flex items-center gap-2"><input type="radio" name="status" value="accepted_risk" @checked(old('status') === 'accepted_risk')> {{ __('J’accepte ce risque jusqu’au :') }}</label>
                            <input type="date" name="until" value="{{ old('until') }}" class="input" min="{{ now()->addDay()->toDateString() }}">
                            @error('until')<p class="error">{{ $message }}</p>@enderror
                            <textarea name="reason" rows="3" class="input" placeholder="{{ __('Pourquoi ?') }}" required>{{ old('reason') }}</textarea>
                            @error('reason')<p class="error">{{ $message }}</p>@enderror
                            <button class="btn-secondary w-full">{{ __('Enregistrer') }}</button>
                        </form>
                    </details>
                @else
                    @if ($finding->status_reason)<p class="mb-3 text-muted">{{ __('Raison :') }} {{ $finding->status_reason }}</p>@endif
                    @if ($finding->accepted_until)<p class="mb-3 text-muted">{{ __('Revient le') }} {{ $finding->accepted_until->locale(app()->getLocale())->isoFormat('LL') }}.</p>@endif
                    <form method="POST" action="{{ route('findings.status', $finding) }}">
                        @csrf
                        <input type="hidden" name="status" value="new">
                        <button class="btn-secondary w-full">{{ __('Rouvrir') }}</button>
                    </form>
                @endif
            </section>

            @if ($members->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="mb-3 font-semibold">{{ __('Suivi') }}</h2>
                    @if ($canManage)
                        <form method="POST" action="{{ route('findings.assign', $finding) }}" class="space-y-3">
                            @csrf
                            <label class="label" for="assignee_id">{{ __('Responsable') }}</label>
                            <select id="assignee_id" name="assignee_id" class="input">
                                <option value="">{{ __('Non attribué') }}</option>
                                @foreach ($members as $m)<option value="{{ $m->id }}" @selected($finding->assignee_id === $m->id)>{{ $m->name }}</option>@endforeach
                            </select>
                            <label class="label" for="due_on">{{ __('Échéance') }}</label>
                            <input id="due_on" type="date" name="due_on" value="{{ $finding->due_on?->toDateString() }}" min="{{ today()->toDateString() }}" class="input">
                            <button class="btn-secondary w-full">{{ __('Enregistrer') }}</button>
                        </form>
                    @else
                        <p>{{ __('Responsable') }} : {{ $finding->assignee?->name ?? __('Non attribué') }}</p>
                    @endif
                </section>

                <section class="card text-sm">
                    <h2 class="mb-3 font-semibold">{{ __('Commentaires') }}</h2>
                    <ul class="mb-4 space-y-3">
                        @forelse ($finding->comments as $c)
                            <li><p class="text-xs text-muted">{{ $c->user?->name ?? __('Ancien membre') }} · {{ $c->created_at->diffForHumans() }}</p><p class="whitespace-pre-line">{{ $c->body }}</p></li>
                        @empty
                            <li class="text-muted">{{ __('Aucun commentaire.') }}</li>
                        @endforelse
                    </ul>
                    @if ($canManage)
                        <form method="POST" action="{{ route('findings.comment', $finding) }}" class="space-y-2">
                            @csrf
                            <textarea name="body" rows="3" class="input" required maxlength="5000" aria-label="{{ __('Commentaire') }}"></textarea>
                            <button class="btn-secondary w-full">{{ __('Commenter') }}</button>
                        </form>
                    @endif
                </section>
            @endif
        </aside>
    </div>
</x-layouts.app>
