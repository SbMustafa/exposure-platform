<x-layouts.app :title="__('Console MSP')">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('Console MSP') }}</h1>
        <p class="text-sm text-muted">{{ __('Vue d’ensemble de toutes vos organisations clientes, les plus exposées en premier.') }}</p>
    </div>

    @if ($rows->isEmpty())
        <div class="card text-center">
            <p class="mb-4 text-muted">{{ __('Vous ne gérez encore aucune organisation.') }}</p>
            <a href="{{ route('org.create') }}" class="btn-primary inline-block">{{ __('Créer une organisation') }}</a>
        </div>
    @else
        {{-- Portfolio KPIs --}}
        <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="card">
                <div class="text-xs text-muted">{{ __('Organisations') }}</div>
                <div class="text-2xl font-bold tabular">{{ $totals['organizations'] }}</div>
            </div>
            <div class="card">
                <div class="text-xs text-muted">{{ __('À traiter en priorité') }}</div>
                <div class="text-2xl font-bold tabular">{{ $totals['needsAttention'] }}</div>
            </div>
            <div class="card">
                <div class="text-xs text-muted">{{ __('Expositions critiques / élevées') }}</div>
                <div class="text-2xl font-bold tabular">
                    <span class="text-red-600">{{ $totals['critical'] }}</span>
                    <span class="text-faint">/</span>
                    <span class="text-orange-600">{{ $totals['high'] }}</span>
                </div>
            </div>
            <div class="card">
                <div class="text-xs text-muted">{{ __('Salariés exposés') }}</div>
                <div class="text-2xl font-bold tabular">{{ $totals['employeesAffected'] }}</div>
            </div>
        </div>

        {{-- One row per client --}}
        <div class="space-y-3">
            @foreach ($rows as $row)
                <div class="card flex flex-col gap-4 sm:flex-row sm:items-center">
                    {{-- Grade + name --}}
                    <div class="flex min-w-0 flex-1 items-center gap-4">
                        <div class="grade-{{ $row['grade'] }} flex h-12 w-12 shrink-0 items-center justify-center rounded-xl border border-line text-xl font-bold tabular">
                            {{ $row['grade'] ?? '—' }}
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="truncate font-semibold">{{ $row['org']->name }}</span>
                                @if ($row['scanning'])
                                    <span class="inline-flex items-center gap-1 text-xs text-muted"><span class="h-2 w-2 animate-pulse rounded-full bg-brand-500"></span>{{ __('Analyse') }}</span>
                                @endif
                            </div>
                            <div class="text-xs text-muted">
                                {{ $row['role']?->label() }}
                                @if ($row['score'] !== null)
                                    · {{ $row['score'] }}/100
                                    @if ($row['delta'] !== null && $row['delta'] !== 0)
                                        <span class="{{ $row['delta'] > 0 ? 'text-emerald-600' : 'text-red-600' }}">{{ $row['delta'] > 0 ? '▲' : '▼' }} {{ abs($row['delta']) }}</span>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Exposure chips --}}
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        @if ($row['critical'] > 0)
                            <span class="rounded-full bg-red-100 px-2.5 py-1 font-medium text-red-700 tabular">{{ $row['critical'] }} {{ __('critiques') }}</span>
                        @endif
                        @if ($row['high'] > 0)
                            <span class="rounded-full bg-orange-100 px-2.5 py-1 font-medium text-orange-700 tabular">{{ $row['high'] }} {{ __('élevées') }}</span>
                        @endif
                        <span class="rounded-full bg-surface-muted px-2.5 py-1 text-muted tabular">{{ $row['open'] }} {{ __('ouvertes') }}</span>
                        @if ($row['employeesAffected'] > 0)
                            <span class="rounded-full bg-surface-muted px-2.5 py-1 text-muted tabular">{{ $row['employeesAffected'] }} {{ __('salariés') }}</span>
                        @endif
                        @if ($row['open'] === 0)
                            <span class="rounded-full bg-emerald-100 px-2.5 py-1 font-medium text-emerald-700">{{ __('Aucune exposition') }}</span>
                        @endif
                    </div>

                    {{-- Open --}}
                    <form method="POST" action="{{ route('workspace.switch') }}" class="shrink-0">
                        @csrf
                        <input type="hidden" name="organization" value="{{ $row['org']->id }}">
                        <button class="btn-secondary w-full sm:w-auto">{{ __('Ouvrir') }}</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif
</x-layouts.app>
