<x-layouts.app title="{{ __('Tableau de bord') }}">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ __('Bonjour :name', ['name' => auth()->user()->name]) }}</h1>
            <p class="flex items-center gap-1.5 text-sm text-muted">
                <x-icon name="clock" class="h-4 w-4" />
                {{ $lastScanAt ? __('Dernière analyse :when', ['when' => \Carbon\Carbon::parse($lastScanAt)->diffForHumans()]) : __('Aucune analyse pour l’instant') }}
            </p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('assets.index') }}" class="btn-secondary">{{ __('Ajouter un élément') }}</a>
            <form method="POST" action="{{ route('scans.all') }}">@csrf<button class="btn-primary" @disabled($scanning)>@if ($scanning)<x-spinner />@else<x-icon name="refresh" class="h-4 w-4" />@endif {{ __('Tout analyser') }}</button></form>
        </div>
    </div>

    @if (! $mfaEnabled)
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-brand-50 p-4 text-sm text-brand-900 ring-1 ring-brand-100">
            <span class="flex items-center gap-2"><x-icon name="lock" class="h-4 w-4" /> {{ __('Protégez ce compte : activez la double authentification ou une passkey.') }}</span>
            <a href="{{ route('settings.security') }}" class="btn-primary">{{ __('Activer') }}</a>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Score --}}
        <section class="card flex flex-col items-center text-center">
            <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-muted">{{ __('Score d’exposition') }}</h2>
            <x-score-ring :score="$score?->score" :grade="$score?->grade" />
            <p class="mt-4 text-sm text-muted">{{ trans_choice(':count problème ouvert|:count problèmes ouverts', $openCount) }} · {{ trans_choice(':count corrigé|:count corrigés', $fixedCount) }}</p>
            @if ($history->count() > 1)
                @php
                    $points = $history->values()->map(fn ($s, $i) => round($i * 200 / max(1, $history->count() - 1), 1).','.round(40 - $s->score * 0.4, 1))->implode(' ');
                @endphp
                <div class="mt-6 w-full">
                    <p class="mb-1 text-left text-xs text-muted">{{ __('Évolution (12 mois)') }}</p>
                    <svg viewBox="0 0 200 40" class="h-12 w-full" preserveAspectRatio="none" aria-hidden="true">
                        <polyline points="{{ $points }}" fill="none" stroke="currentColor" stroke-width="2" class="text-brand-500" vector-effect="non-scaling-stroke"/>
                    </svg>
                </div>
            @endif
        </section>

        {{-- What is exposed, by kind --}}
        <section class="grid grid-cols-2 gap-4 lg:col-span-2">
            @foreach ($categories as $c)
                <a href="{{ $c['url'] }}" class="card group flex flex-col justify-between p-5 transition hover:border-brand-200 hover:shadow">
                    <div class="flex items-center justify-between">
                        <span @class(['flex h-10 w-10 items-center justify-center rounded-lg', 'bg-red-50 text-red-600' => $c['count'] > 0, 'bg-emerald-50 text-emerald-600' => $c['count'] === 0])>
                            <x-icon :name="$c['icon']" />
                        </span>
                        <x-icon name="chevron" class="h-4 w-4 text-faint group-hover:text-brand-500" />
                    </div>
                    <div class="mt-4">
                        <p class="text-3xl font-bold">{{ $c['count'] }}</p>
                        <p class="font-medium text-ink">{{ __($c['label']) }}</p>
                        <p class="text-xs text-muted">{{ $c['count'] === 0 ? __('Rien à signaler') : __($c['hint']) }}</p>
                    </div>
                </a>
            @endforeach
        </section>

        {{-- Next actions --}}
        <section class="card lg:col-span-2">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">{{ __('Vos 3 prochaines actions') }}</h2>
                @if ($openCount)<a href="{{ route('findings.next') }}" class="btn-primary">{{ __('Commencer') }}</a>@endif
            </div>
            @forelse ($topActions as $item)
                <a href="{{ route('findings.show', $item['finding']) }}" class="flex items-start gap-4 rounded-lg border-t border-line px-2 py-4 first:border-t-0 hover:bg-surface-muted">
                    <x-severity :severity="$item['finding']->severity" class="mt-0.5 shrink-0" />
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-ink">{{ $item['finding']->localizedTitle() }}</p>
                        @if ($item['step'])<p class="text-sm text-muted">{{ __('Prochaine étape :') }} {{ $item['step']['title'] }}</p>@endif
                    </div>
                    @if ($item['step'])<span class="shrink-0 text-xs text-faint">{{ $item['step']['minutes'] }} min</span>@endif
                </a>
            @empty
                <p class="py-6 text-center text-muted">{{ $scanning ? __('La première analyse est en cours.') : __('Rien à faire pour l’instant. Nous continuons de surveiller.') }}</p>
            @endforelse
        </section>

        {{-- Recent activity --}}
        <section class="card">
            <h2 class="mb-4 text-lg font-semibold">{{ __('Activité récente') }}</h2>
            <ol class="space-y-4">
                @forelse ($recent as $f)
                    <li class="flex gap-3">
                        <span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-red-500' => $f->status->isOpen(), 'bg-emerald-500' => ! $f->status->isOpen()])></span>
                        <a href="{{ route('findings.show', $f) }}" class="min-w-0 hover:underline">
                            <p class="truncate text-sm font-medium text-ink">{{ $f->localizedTitle() }}</p>
                            <p class="text-xs text-muted">{{ $f->first_seen_at->diffForHumans() }} · {{ $f->status->label() }}</p>
                        </a>
                    </li>
                @empty
                    <li class="text-sm text-muted">{{ __('Aucune activité pour l’instant.') }}</li>
                @endforelse
            </ol>
        </section>

        {{-- Monitored items --}}
        <section class="card p-0 lg:col-span-3">
            <div class="flex items-center justify-between px-6 py-4">
                <h2 class="text-lg font-semibold">{{ __('Éléments surveillés') }}</h2>
                <a href="{{ route('assets.index') }}" class="btn-link">{{ __('Gérer') }}</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-y border-line bg-surface-muted text-xs uppercase tracking-wide text-muted">
                        <tr><th class="px-6 py-2">{{ __('Élément') }}</th><th class="px-6 py-2">{{ __('Statut') }}</th><th class="px-6 py-2">{{ __('Problèmes ouverts') }}</th><th class="px-6 py-2">{{ __('Dernière analyse') }}</th></tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($assets as $asset)
                            <tr class="hover:bg-surface-muted">
                                <td class="px-6 py-3">
                                    <a href="{{ route('assets.show', $asset) }}" class="flex items-center gap-2 font-medium text-ink hover:text-brand-700">
                                        <x-icon :name="match ($asset->type->value) { 'domain' => 'globe', 'username' => 'eye', default => 'mail' }" class="h-4 w-4 text-faint" />
                                        {{ $asset->display_value }}
                                    </a>
                                </td>
                                <td class="px-6 py-3 text-muted">{{ $asset->status->label() }}</td>
                                <td class="px-6 py-3">
                                    @if ($asset->open_findings_count)<span class="badge bg-red-50 text-red-700 ring-1 ring-red-200">{{ $asset->open_findings_count }}</span>@else<span class="badge bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200">0</span>@endif
                                </td>
                                <td class="px-6 py-3 text-muted">
                                    @if ($asset->is_scanning)<span class="flex items-center gap-1.5 text-brand-700"><x-spinner /> {{ __('en cours') }}</span>
                                    @else {{ $asset->last_scanned_at?->diffForHumans() ?? '—' }} @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-8 text-center text-muted">{{ __('Aucun élément.') }} <a href="{{ route('assets.index') }}" class="btn-link">{{ __('Ajouter un élément') }}</a></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
