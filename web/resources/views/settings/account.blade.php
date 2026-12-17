<x-layouts.app :title="__('Mes données et mon compte')">
    <h1 class="mb-4 text-2xl font-bold">{{ __('Paramètres') }}</h1>
    @include('settings._nav')

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h2 class="text-lg font-semibold">{{ __('Exporter mes données') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('Tout ce que nous conservons sur vous : profil, éléments surveillés, résultats, historique du score et journal de sécurité.') }}</p>
            <div class="mt-4 flex flex-wrap gap-2">
                <a href="{{ route('account.export.json') }}" class="btn-secondary">{{ __('Tout exporter (JSON)') }}</a>
                <a href="{{ route('account.export.csv') }}" class="btn-secondary">{{ __('Résultats (CSV)') }}</a>
            </div>
        </section>

        <section class="card border-red-200">
            <h2 class="text-lg font-semibold text-red-700">{{ __('Supprimer mon compte') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('Nous vous envoyons un lien de confirmation par email. Après confirmation, le compte est désactivé immédiatement, la surveillance s’arrête, et toutes vos données sont effacées sous 30 jours.') }}</p>
            <form method="POST" action="{{ route('account.delete.request') }}" class="mt-4">
                @csrf
                <button class="btn-danger">{{ __('Recevoir le lien de suppression') }}</button>
            </form>
        </section>
    </div>
</x-layouts.app>
