<x-layouts.app title="{{ __('Résultats') }}">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('Résultats') }}</h1>
        <p class="text-muted">{{ __('Triés par gravité, puis par rapidité de correction.') }}</p>
    </div>

    {{-- Category tabs: one click per kind of exposure. --}}
    @php
        $tabs = array_filter([
            [null, 'Tous', $counts['all'] ?? 0],
            ['breach', 'Fuites', $counts['breach'] ?? 0],
            ['stealer', 'Logiciels espions', $counts['stealer'] ?? 0],
            ['footprint', 'Comptes', $counts['footprint'] ?? 0],
            ($workspace->isOrganization() || ($counts['domain'] ?? 0) > 0) ? ['domain', 'Domaines', $counts['domain'] ?? 0] : null,
        ]);
    @endphp
    <div class="mb-4 flex flex-wrap gap-2 border-b border-line-strong">
        @foreach ($tabs as [$module, $label, $count])
            @php($activeTab = ($filters['module'] ?? null) === $module)
            <a href="{{ route('findings.index', array_filter(['module' => $module, 'statut' => $filters['statut'] !== 'ouverts' ? $filters['statut'] : null])) }}"
               @class(['-mb-px flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium', 'border-brand-600 text-brand-700' => $activeTab, 'border-transparent text-muted hover:text-ink' => ! $activeTab])>
                {{ __($label) }} <span class="rounded-full bg-surface-muted px-2 py-0.5 text-xs text-muted">{{ $count }}</span>
            </a>
        @endforeach
    </div>

    <details class="mb-4 text-sm" @if (array_filter(\Illuminate\Support\Arr::except($filters, ['module', 'statut']))) open @endif>
    <summary class="mb-2 cursor-pointer font-medium text-muted">{{ __('Filtres avancés') }}</summary>
    <form method="GET" class="mb-4 flex flex-wrap gap-2 text-sm">
        @if ($filters['module'] ?? null)<input type="hidden" name="module" value="{{ $filters['module'] }}">@endif
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Rechercher') }}" class="input w-48 py-2" aria-label="{{ __('Rechercher') }}">
        <select name="statut" class="input w-auto py-2" aria-label="{{ __('Statut') }}">
            @foreach (['ouverts' => 'Ouverts', 'resolus' => 'Résolus et écartés', 'tous' => 'Tous'] as $value => $label)
                <option value="{{ $value }}" @selected($filters['statut'] === $value)>{{ __($label) }}</option>
            @endforeach
        </select>
        <select name="gravite" class="input w-auto py-2" aria-label="{{ __('Gravité') }}">
            <option value="">{{ __('Toutes gravités') }}</option>
            @foreach (\App\Enums\Severity::ordered() as $sev)
                <option value="{{ $sev->value }}" @selected(($filters['gravite'] ?? null) === $sev->value)>{{ $sev->label() }}</option>
            @endforeach
        </select>
        <select name="element" class="input w-auto max-w-48 py-2" aria-label="{{ __('Élément') }}">
            <option value="">{{ __('Tous éléments') }}</option>
            @foreach ($assets as $a)
                <option value="{{ $a->id }}" @selected(($filters['element'] ?? null) === $a->id)>{{ $a->display_value }}</option>
            @endforeach
        </select>
        @if ($members->isNotEmpty())
            <select name="responsable" class="input w-auto py-2" aria-label="{{ __('Responsable') }}">
                <option value="">{{ __('Tous responsables') }}</option>
                <option value="aucun" @selected(($filters['responsable'] ?? null) === 'aucun')>{{ __('Non attribué') }}</option>
                @foreach ($members as $m)
                    <option value="{{ $m->id }}" @selected(($filters['responsable'] ?? null) === (string) $m->id)>{{ $m->name }}</option>
                @endforeach
            </select>
        @endif
        <select name="age" class="input w-auto py-2" aria-label="{{ __('Ancienneté') }}">
            <option value="">{{ __('Toute ancienneté') }}</option>
            @foreach (['7', '30', '90'] as $d)
                <option value="{{ $d }}" @selected(($filters['age'] ?? null) === $d)>{{ __('Plus de :days jours', ['days' => $d]) }}</option>
            @endforeach
        </select>
        <button class="btn-secondary">{{ __('Filtrer') }}</button>
    </form>
    </details>

    <form method="POST" action="{{ route('findings.bulk') }}">
        @csrf
        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
            <span class="text-muted">{{ __('Sélection :') }}</span>
            <select name="action" class="input w-auto py-1.5" aria-label="{{ __('Action groupée') }}">
                <option value="export">{{ __('Exporter (CSV)') }}</option>
                @if ($workspace->can('manage_findings'))
                    @if ($members->isNotEmpty())<option value="assign">{{ __('Attribuer à…') }}</option>@endif
                    <option value="false_positive">{{ __('Marquer faux positif') }}</option>
                @endif
            </select>
            @if ($members->isNotEmpty())
                <select name="assignee_id" class="input w-auto py-1.5" aria-label="{{ __('Responsable') }}">
                    <option value="">{{ __('Personne') }}</option>
                    @foreach ($members as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach
                </select>
            @endif
            <input name="reason" class="input w-56 py-1.5" placeholder="{{ __('Raison (faux positif)') }}">
            <button class="btn-secondary py-1.5">{{ __('Appliquer') }}</button>
            @error('ids')<span class="error">{{ __('Cochez au moins un résultat.') }}</span>@enderror
            @error('reason')<span class="error">{{ $message }}</span>@enderror
        </div>

        <div class="card p-0">
            @forelse ($findings as $finding)
                <div class="flex flex-wrap items-center gap-4 border-t border-line px-6 py-4 first:border-t-0 hover:bg-surface-muted">
                    <input type="checkbox" name="ids[]" value="{{ $finding->id }}" class="rounded border-line-strong" aria-label="{{ __('Sélectionner') }}">
                    <x-severity :severity="$finding->severity" class="shrink-0" />
                    <a href="{{ route('findings.show', $finding) }}" class="min-w-0 flex-1">
                        <p class="font-medium text-ink">{{ $finding->localizedTitle() }}</p>
                        <p class="text-sm text-muted">
                            {{ $finding->asset->display_value }}
                            @if ($finding->occurred_on) · {{ $finding->occurred_on->locale(app()->getLocale())->isoFormat('MMMM YYYY') }} @endif
                            @if ($finding->came_back) · <span class="text-red-600">{{ __('revenu') }}</span> @endif
                            @if ($finding->assignee_id) · {{ $members->firstWhere('id', $finding->assignee_id)?->name }}@endif
                            @if ($finding->due_on) · <span @class(['text-red-600' => $finding->due_on->isPast()])>{{ __('échéance :date', ['date' => $finding->due_on->isoFormat('L')]) }}</span>@endif
                        </p>
                    </a>
                    <span class="text-sm text-muted">{{ $finding->status->label() }}</span>
                </div>
            @empty
                <p class="px-6 py-12 text-center text-muted">{{ __('Aucun résultat avec ces filtres.') }}</p>
            @endforelse
        </div>
    </form>
</x-layouts.app>
