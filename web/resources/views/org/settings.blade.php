<x-layouts.app :title="__('Paramètres')">
    <h1 class="mb-4 text-2xl font-bold">{{ $organization->name }}</h1>
    @include('org._nav')

    <div class="grid gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('org.update') }}" class="card space-y-4" enctype="multipart/form-data">
            @csrf @method('PUT')
            <x-field name="name" :label="__('Nom')" :value="$organization->name" required />
            <x-field name="siren" :label="__('SIREN')" :value="$organization->siren" maxlength="9" />
            <x-field name="billing_email" :label="__('Email de facturation')" type="email" :value="$organization->billing_email" />
            <div>
                <label for="digest_frequency" class="label">{{ __('Résumé des gravités moyenne et faible') }}</label>
                <select id="digest_frequency" name="digest_frequency" class="input">
                    <option value="daily" @selected($organization->digest_frequency === 'daily')>{{ __('Quotidien') }}</option>
                    <option value="weekly" @selected($organization->digest_frequency === 'weekly')>{{ __('Hebdomadaire') }}</option>
                </select>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="monthly_report" value="0">
                <input type="checkbox" name="monthly_report" value="1" class="rounded border-line-strong" @checked($organization->monthly_report)>
                {{ __('Envoyer chaque mois la synthèse PDF au propriétaire et aux administrateurs') }}
            </label>

            <fieldset class="space-y-3 border-t border-line pt-4">
                <legend class="label">{{ __('Alertes vers un canal (Slack ou Teams)') }}</legend>
                <p class="text-sm text-muted">{{ __('Les expositions importantes — et le résumé quotidien ou hebdomadaire — arrivent dans un canal d’équipe. Le message ne contient jamais la donnée exposée : seulement le type, le nombre et un lien.') }}</p>
                <div>
                    <label for="alert_webhook_type" class="label">{{ __('Service') }}</label>
                    <select id="alert_webhook_type" name="alert_webhook_type" class="input">
                        <option value="" @selected(! $organization->alert_webhook_type)>{{ __('Aucun') }}</option>
                        <option value="slack" @selected($organization->alert_webhook_type === 'slack')>Slack</option>
                        <option value="teams" @selected($organization->alert_webhook_type === 'teams')>Microsoft Teams</option>
                    </select>
                </div>
                <x-field name="alert_webhook_url" :label="__('URL du webhook entrant')" :value="$organization->alert_webhook_url"
                         placeholder="https://hooks.slack.com/services/…" :hint="__('Créez un webhook entrant dans Slack ou Teams, puis collez l’URL ici.')" />
                @if ($organization->alert_webhook_failing_since)
                    <p class="error">{{ __('Les derniers envois échouent depuis le :date. Vérifiez l’URL.', ['date' => $organization->alert_webhook_failing_since->isoFormat('LL')]) }}</p>
                @endif
            </fieldset>

            <fieldset class="space-y-3 border-t border-line pt-4">
                <legend class="label">{{ __('Marque des rapports PDF') }}</legend>
                <p class="text-sm text-muted">{{ __('Votre logo et votre couleur apparaissent en haut des rapports remis à vos clients.') }}</p>
                <div>
                    <label class="label">{{ __('Logo') }}</label>
                    @if ($organization->brandLogoDataUri())
                        <img src="{{ $organization->brandLogoDataUri() }}" alt="{{ __('Logo actuel') }}" class="mb-2 max-h-16">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="remove_logo" value="1" class="rounded border-line-strong">
                            {{ __('Retirer le logo actuel') }}
                        </label>
                    @endif
                    <input type="file" name="logo" accept="image/png,image/jpeg" class="input">
                    <p class="mt-1 text-xs text-muted">{{ __('PNG ou JPG, 512 Ko maximum.') }}</p>
                    @error('logo')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="brand_color" class="label">{{ __('Couleur d’accent') }}</label>
                    <input type="color" id="brand_color" name="brand_color" value="{{ $organization->brandColor() }}" class="h-10 w-16 rounded border border-line-strong">
                    @error('brand_color')<p class="error">{{ $message }}</p>@enderror
                </div>
            </fieldset>

            <button class="btn-primary">{{ __('Enregistrer') }}</button>
        </form>

        <div class="space-y-6">
            @if ($organization->hasWebhook())
                <section class="card">
                    <h2 class="mb-2 font-semibold">{{ __('Tester le canal d’alerte') }}</h2>
                    <p class="mb-4 text-sm text-muted">{{ __('Envoie un message de test dans votre canal :service.', ['service' => $organization->alert_webhook_type === 'teams' ? 'Teams' : 'Slack']) }}</p>
                    <form method="POST" action="{{ route('org.webhook.test') }}">@csrf<button class="btn-secondary">{{ __('Envoyer un test') }}</button></form>
                </section>
            @endif
            @unless ($canDelete)
                <section class="card">
                    <h2 class="mb-2 font-semibold">{{ __('Quitter l’organisation') }}</h2>
                    <form method="POST" action="{{ route('org.leave') }}" data-confirm="{{ __('Quitter cette organisation ?') }}">@csrf<button class="btn-danger">{{ __('Quitter') }}</button></form>
                </section>
            @endunless
            @if ($canDelete)
                <section class="card border-red-200">
                    <h2 class="mb-2 font-semibold text-red-700">{{ __('Supprimer l’organisation') }}</h2>
                    <p class="mb-4 text-sm text-muted">{{ __('Supprime définitivement les domaines, salariés surveillés, résultats, rapports et le journal d’audit. Pensez à résilier l’abonnement.') }}</p>
                    <form method="POST" action="{{ route('org.destroy') }}" class="space-y-3">
                        @csrf @method('DELETE')
                        <x-field name="confirm_name" :label="__('Tapez le nom de l’organisation pour confirmer')" required />
                        <button class="btn-danger">{{ __('Supprimer définitivement') }}</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-layouts.app>
