<x-layouts.app :title="__('Préférences')">
    <h1 class="mb-4 text-2xl font-bold">{{ __('Paramètres') }}</h1>
    @include('settings._nav')

    <form method="POST" action="{{ route('settings.preferences.update') }}" class="grid gap-6 lg:grid-cols-2">
        @csrf @method('PUT')
        <section class="card space-y-4">
            <h2 class="text-lg font-semibold">{{ __('Profil') }}</h2>
            <x-field name="name" :label="__('Nom')" :value="$user->name" required />
            <div>
                <label for="locale" class="label">{{ __('Langue') }}</label>
                <select id="locale" name="locale" class="input">
                    <option value="fr" @selected(old('locale', $user->locale) === 'fr')>Français</option>
                    <option value="en" @selected(old('locale', $user->locale) === 'en')>English</option>
                </select>
            </div>
            <div>
                <label for="timezone" class="label">{{ __('Fuseau horaire') }}</label>
                <select id="timezone" name="timezone" class="input">
                    @foreach (\DateTimeZone::listIdentifiers(\DateTimeZone::EUROPE | \DateTimeZone::AMERICA | \DateTimeZone::AFRICA | \DateTimeZone::INDIAN | \DateTimeZone::PACIFIC | \DateTimeZone::ATLANTIC | \DateTimeZone::ASIA | \DateTimeZone::UTC) as $tz)
                        <option value="{{ $tz }}" @selected(old('timezone', $user->timezone) === $tz)>{{ $tz }}</option>
                    @endforeach
                </select>
                @error('timezone')<p class="error">{{ $message }}</p>@enderror
            </div>
            <p class="text-sm text-muted">{{ __('Email du compte') }} : {{ $user->email }}</p>
        </section>

        <section class="card space-y-4">
            <h2 class="text-lg font-semibold">{{ __('Alertes') }}</h2>
            <p class="text-sm text-muted">{{ __('Les problèmes critiques et élevés sont signalés immédiatement. Les autres sont regroupés dans un résumé.') }}</p>
            <div>
                <label for="digest_frequency" class="label">{{ __('Résumé des gravités moyenne et faible') }}</label>
                <select id="digest_frequency" name="digest_frequency" class="input">
                    <option value="daily" @selected(old('digest_frequency', $user->digest_frequency) === 'daily')>{{ __('Quotidien') }}</option>
                    <option value="weekly" @selected(old('digest_frequency', $user->digest_frequency) === 'weekly')>{{ __('Hebdomadaire') }}</option>
                </select>
            </div>
            <fieldset>
                <legend class="label">{{ __('Heures calmes (aucune alerte)') }}</legend>
                <div class="flex items-center gap-2">
                    <input type="time" name="quiet_start" value="{{ old('quiet_start', $user->quiet_start ? substr($user->quiet_start, 0, 5) : '') }}" class="input" aria-label="{{ __('Début') }}">
                    <span class="text-muted">→</span>
                    <input type="time" name="quiet_end" value="{{ old('quiet_end', $user->quiet_end ? substr($user->quiet_end, 0, 5) : '') }}" class="input" aria-label="{{ __('Fin') }}">
                </div>
                @error('quiet_start')<p class="error">{{ $message }}</p>@enderror
                @error('quiet_end')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <label class="flex items-start gap-2 text-sm text-ink">
                <input type="hidden" name="quiet_bypass_critical" value="0">
                <input type="checkbox" name="quiet_bypass_critical" value="1" class="mt-0.5 rounded border-line-strong" @checked(old('quiet_bypass_critical', $user->quiet_bypass_critical))>
                {{ __('Les alertes critiques peuvent me prévenir même pendant les heures calmes') }}
            </label>
            <label class="flex items-start gap-2 text-sm text-ink">
                <input type="hidden" name="marketing_opt_in" value="0">
                <input type="checkbox" name="marketing_opt_in" value="1" class="mt-0.5 rounded border-line-strong" @checked(old('marketing_opt_in', $user->marketing_opt_in))>
                {{ __('Recevoir des conseils et nouveautés par email') }}
            </label>
        </section>

        <section class="card space-y-4 lg:col-span-2" id="identite">
            <h2 class="text-lg font-semibold">{{ __('Profil d’identité') }}</h2>
            <p class="text-sm text-muted">{{ __('Facultatif. Sert à reconnaître ce qui vous concerne dans votre fiche d’exposition. Ces informations ne sont jamais utilisées seules pour chercher dans les fuites.') }}</p>
            @php($id = $user->identity())
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="id_first_name" :label="__('Prénom')" :value="$id['first_name'] ?? ''" />
                <x-field name="id_last_name" :label="__('Nom')" :value="$id['last_name'] ?? ''" />
                <x-field name="id_birth_year" :label="__('Année de naissance')" type="number" :value="$id['birth_year'] ?? ''" />
                <x-field name="id_city" :label="__('Ville')" :value="$id['city'] ?? ''" />
            </div>
        </section>

        <div class="lg:col-span-2"><button class="btn-primary">{{ __('Enregistrer') }}</button></div>
    </form>
</x-layouts.app>
