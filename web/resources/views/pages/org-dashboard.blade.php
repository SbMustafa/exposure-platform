<x-layouts.app :title="$organization->name">
    @if ($paused)
        <div class="mb-6 rounded-lg bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200">
            {{ __('L’abonnement de cette organisation n’est pas actif : la surveillance est suspendue. Vos données sont conservées.') }}
            @if ($workspace->can('manage_billing'))<a href="{{ route('billing.show') }}" class="ml-2 font-semibold underline">{{ __('Réactiver') }}</a>@endif
        </div>
    @elseif ($organization->trial_ends_at?->isFuture() && ! $organization->subscription_status)
        <div class="mb-6 rounded-lg bg-brand-50 p-4 text-sm text-brand-900 ring-1 ring-brand-100">
            {{ __('Essai Business : encore :days jours.', ['days' => (int) ceil(now()->diffInDays($organization->trial_ends_at))]) }}
        </div>
    @endif

    <h1 class="mb-6 text-2xl font-bold">{{ $organization->name }}</h1>

    @if ($domains->isEmpty())
        <section class="card mb-6 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold">{{ __('Première étape : ajoutez le domaine de l’entreprise') }}</h2>
                <p class="text-sm text-muted">{{ __('Il permet d’analyser votre configuration email, vos services exposés et de surveiller les adresses de vos salariés.') }}</p>
            </div>
            @if ($workspace->can('manage_assets'))<a href="{{ route('assets.index') }}" class="btn-primary">{{ __('Ajouter un domaine') }}</a>@endif
        </section>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card flex flex-col items-center text-center">
            <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-muted">{{ __('Score de l’entreprise') }}</h2>
            <x-score-ring :score="$score?->score" :grade="$score?->grade" />
            @if ($score && $previousScore !== null)
                @php($delta = $score->score - $previousScore)
                <p @class(['mt-4 text-sm', 'text-emerald-700' => $delta > 0, 'text-red-700' => $delta < 0, 'text-muted' => $delta === 0])>
                    {{ $delta === 0 ? __('Stable par rapport au mois dernier') : __(':delta points par rapport au mois dernier', ['delta' => ($delta > 0 ? '+' : '').$delta]) }}
                </p>
            @endif
            @if ($scanning)<p class="mt-2 text-sm text-brand-700">{{ __('Analyse en cours…') }}</p>@endif
        </section>

        <section class="card lg:col-span-2">
            <h2 class="mb-4 text-lg font-semibold">{{ __('En résumé') }}</h2>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach ($bySeverity as $sev => $count)
                    <div class="rounded-lg bg-surface-muted p-4 text-center">
                        <p class="text-3xl font-bold">{{ $count }}</p>
                        <x-severity :severity="\App\Enums\Severity::from($sev)" class="mt-1" />
                    </div>
                @endforeach
            </div>
            <ul class="mt-6 space-y-2 text-sm text-ink">
                <li>{{ trans_choice(':count problème corrigé ce mois-ci.|:count problèmes corrigés ce mois-ci.', $fixedThisMonth) }}</li>
                <li>{{ __(':affected salariés sur :total ont une adresse exposée dans une fuite.', ['affected' => $employeesAffected, 'total' => $employeesTotal]) }}</li>
            </ul>
        </section>

        <section class="card lg:col-span-3">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">{{ __('Priorités') }}</h2>
                @if ($workspace->can('view_findings') && $openCount)<a href="{{ route('findings.next') }}" class="btn-primary">{{ __('Commencer') }}</a>@endif
            </div>
            @forelse ($topActions as $item)
                <div class="flex items-start gap-4 border-t border-line py-4 first:border-t-0">
                    <x-severity :severity="$item['finding']->severity" class="mt-0.5 shrink-0" />
                    <div class="min-w-0">
                        @if ($workspace->can('view_findings'))
                            <a href="{{ route('findings.show', $item['finding']) }}" class="font-medium text-ink hover:underline">{{ $item['finding']->localizedTitle() }}</a>
                        @else
                            <p class="font-medium text-ink">{{ $item['finding']->localizedTitle() }}</p>
                        @endif
                        @if ($item['step'])<p class="text-sm text-muted">{{ __('Prochaine étape :') }} {{ $item['step']['title'] }}</p>@endif
                    </div>
                </div>
            @empty
                <p class="py-6 text-center text-muted">{{ __('Rien à faire pour l’instant. Nous continuons de surveiller.') }}</p>
            @endforelse
        </section>
    </div>
</x-layouts.app>
