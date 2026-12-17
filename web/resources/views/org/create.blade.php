<x-layouts.app :title="__('Créer une organisation')">
    <div class="mx-auto max-w-lg">
        <h1 class="mb-2 text-2xl font-bold">{{ __('Créer une organisation') }}</h1>
        <p class="mb-6 text-muted">{{ __('Un espace séparé de votre espace personnel, pour surveiller les domaines et les adresses de votre entreprise avec votre équipe. Essai de :days jours, sans carte bancaire.', ['days' => config('plans.business_trial_days')]) }}</p>
        <form method="POST" action="{{ route('org.store') }}" class="card space-y-4">
            @csrf
            <x-field name="name" :label="__('Nom de l’entreprise')" required maxlength="120" />
            <x-field name="siren" :label="__('SIREN (facultatif, pour les factures)')" inputmode="numeric" maxlength="9" />
            <button class="btn-primary w-full">{{ __('Créer') }}</button>
        </form>
    </div>
</x-layouts.app>
