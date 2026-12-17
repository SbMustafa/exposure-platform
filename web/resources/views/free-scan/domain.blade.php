{{-- Plain refresh while the passive checks run: no script needed. --}}
<x-layouts.public :title="$teaser['domain']" :refresh="$teaser['status'] === 'pending' ? 5 : null">
    <div class="mx-auto max-w-2xl px-4 py-16">
        <p class="text-sm text-muted">{{ __('Analyse passive de') }}</p>
        <h1 class="text-3xl font-bold">{{ $teaser['domain'] }}</h1>

        @if ($teaser['status'] === 'pending')
            <div class="card mt-8 text-center">
                <p class="text-ink">{{ __('Analyse en cours… Cette page se met à jour toute seule (une à deux minutes).') }}</p>
            </div>
        @elseif ($teaser['status'] === 'failed')
            <div class="card mt-8 text-center text-ink">{{ __('L’analyse n’a pas pu aboutir. Réessayez dans quelques minutes.') }}</div>
        @else
            <div class="mt-8 grid gap-6 sm:grid-cols-2">
                <section class="card text-center">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-muted">{{ __('Sécurité email') }}</h2>
                    <p class="mt-2 text-6xl font-bold grade-{{ $teaser['email_grade'] ?? 'F' }}">{{ $teaser['email_grade'] ?? '—' }}</p>
                    <p class="mt-2 text-xs text-muted">SPF · DKIM · DMARC</p>
                </section>
                <section class="card">
                    <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-muted">{{ __('Problèmes détectés') }}</h2>
                    <ul class="space-y-2">
                        @foreach (\App\Enums\Severity::ordered() as $sev)
                            @continue($sev === \App\Enums\Severity::Info)
                            <li class="flex items-center justify-between"><x-severity :severity="$sev" /> <span class="text-lg font-semibold">{{ $teaser['counts'][$sev->value] ?? 0 }}</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-xs text-muted">{{ trans_choice(':count sous-domaine public|:count sous-domaines publics', $teaser['subdomains'] ?? 0) }}</p>
                </section>
            </div>
            <div class="card mt-6 text-center">
                <p class="text-ink">{{ __('Le détail de chaque problème et les corrections pas à pas sont réservés au propriétaire du domaine, après vérification.') }}</p>
                <a href="{{ auth()->check() ? route('assets.index') : route('register') }}" class="btn-primary mt-4">{{ __('Vérifier mon domaine et voir le détail') }}</a>
            </div>
        @endif
        <p class="mt-6 text-xs text-muted">{{ __('Analyse passive : nous lisons uniquement des données publiques (DNS, certificats, bases tierces), sans jamais contacter vos serveurs.') }}</p>
    </div>
</x-layouts.public>
