<x-layouts.app :title="__('Rapports')">
    <h1 class="mb-6 text-2xl font-bold">{{ __('Rapports') }}</h1>
    <div class="grid gap-6 md:grid-cols-2">
        <section class="card">
            <h2 class="font-semibold">{{ __('Synthèse dirigeant') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('Score, évolution, principaux risques et progrès, en une à deux pages.') }}</p>
            <a href="{{ route('org.reports.download', 'executive') }}" class="btn-primary mt-4">{{ __('Télécharger (PDF)') }}</a>
        </section>
        @if ($canTechnical)
            <section class="card">
                <h2 class="font-semibold">{{ __('Rapport technique') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('Chaque problème ouvert avec ses éléments de preuve et les étapes de correction.') }}</p>
                <a href="{{ route('org.reports.download', 'technical') }}" class="btn-secondary mt-4">{{ __('Télécharger (PDF)') }}</a>
            </section>
        @endif
        @if ($canTechnical)
            <section class="card">
                <h2 class="font-semibold">{{ __('Export des résultats') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('Tous les résultats dans un fichier à intégrer à vos outils ou au rapport de votre client.') }}</p>
                <div class="mt-4 flex gap-3">
                    <a href="{{ route('org.reports.export', 'csv') }}" class="btn-secondary">{{ __('Télécharger (CSV)') }}</a>
                    <a href="{{ route('org.reports.export', 'json') }}" class="btn-secondary">{{ __('Télécharger (JSON)') }}</a>
                </div>
            </section>
        @endif
    </div>
    <p class="mt-6 text-sm text-muted">{{ $organization->monthly_report ? __('La synthèse est aussi envoyée chaque mois au propriétaire et aux administrateurs.') : __('L’envoi mensuel automatique est désactivé dans les paramètres.') }}</p>
</x-layouts.app>
