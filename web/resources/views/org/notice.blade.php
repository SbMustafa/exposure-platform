<x-layouts.app :title="__('Notice d’information')">
    <a href="{{ route('org.employees') }}" class="btn-link">← {{ __('Salariés') }}</a>
    <p class="mt-4 mb-6 text-sm text-muted">{{ __('Modèle à adapter et à diffuser à vos salariés avant le début de la surveillance (email, intranet ou affichage). Faites-le relire par votre DPO ou votre conseil.') }}</p>
    <article class="card prose max-w-3xl space-y-4 text-sm leading-relaxed">
        <h1 class="text-xl font-bold">{{ __('Information sur la surveillance des fuites de données des adresses professionnelles') }}</h1>
        <p>{{ __(':org surveille les adresses email professionnelles en :domains afin de détecter leur présence dans des fuites de données publiques et de protéger l’entreprise contre le phishing et l’usurpation de comptes.', ['org' => $organization->name, 'domains' => implode(', ', array_map(fn ($d) => '@'.$d, $domains)) ?: '@…']) }}</p>
        <h2 class="font-semibold">{{ __('Données concernées') }}</h2>
        <p>{{ __('Votre adresse professionnelle, et la liste des fuites dans lesquelles elle apparaît (nom du service touché, date, types de données exposées). Aucun mot de passe n’est collecté ni affiché, et aucune donnée personnelle n’est recherchée.') }}</p>
        <h2 class="font-semibold">{{ __('Finalité et base légale') }}</h2>
        <p>{{ __('Sécurité du système d’information de l’entreprise, sur la base de son intérêt légitime (article 6.1.f du RGPD).') }}</p>
        <h2 class="font-semibold">{{ __('Qui voit quoi') }}</h2>
        <p>{{ __('Les personnes chargées de la sécurité voient qu’une adresse apparaît dans une fuite et si le problème est traité. Elles ne voient jamais vos mots de passe.') }}</p>
        <h2 class="font-semibold">{{ __('Durée de conservation') }}</h2>
        <p>{{ __('Pendant votre présence dans l’entreprise. À votre départ, la surveillance s’arrête et les résultats sont supprimés sous 30 jours.') }}</p>
        <h2 class="font-semibold">{{ __('Vos droits') }}</h2>
        <p>{{ __('Vous disposez d’un droit d’accès, de rectification, d’opposition et de limitation. Contact : :email. Vous pouvez aussi introduire une réclamation auprès de la CNIL.', ['email' => $organization->billing_email ?: '…']) }}</p>
    </article>
</x-layouts.app>
