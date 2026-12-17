<x-layouts.app title="{{ __('Sécurité du compte') }}">
    <h1 class="mb-4 text-2xl font-bold">{{ __('Paramètres') }}</h1>
    @include('settings._nav')

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Two-factor authentication (TOTP). No SMS: SIM swapping defeats it. --}}
        <section class="card">
            <h2 class="text-lg font-semibold">{{ __('Double authentification') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('Un code à 6 chiffres généré par une application (Google Authenticator, Aegis, 1Password…), demandé à chaque connexion.') }}</p>

            @if ($user->hasTwoFactorEnabled())
                <p class="mt-4 badge bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200">{{ __('Activée') }}</p>

                @if (in_array(session('status'), ['two-factor-authentication-confirmed', 'recovery-codes-generated'], true))
                    <div class="mt-4 rounded-lg bg-amber-50 p-4 ring-1 ring-amber-200">
                        <p class="text-sm font-medium text-amber-900">{{ __('Codes de secours : notez-les maintenant, ils ne seront plus affichés.') }}</p>
                        <ul class="mt-3 grid grid-cols-2 gap-1 font-mono text-sm">
                            @foreach ($user->recoveryCodes() as $code)<li>{{ $code }}</li>@endforeach
                        </ul>
                    </div>
                @endif

                <div class="mt-4 flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}">
                        @csrf
                        <button class="btn-secondary">{{ __('Nouveaux codes de secours') }}</button>
                    </form>
                    <form method="POST" action="{{ route('two-factor.disable') }}" data-confirm="{{ __('Désactiver la double authentification ?') }}">
                        @csrf @method('DELETE')
                        <button class="btn-danger">{{ __('Désactiver') }}</button>
                    </form>
                </div>
            @elseif ($pendingTwoFactor)
                <p class="mt-4 text-sm text-ink">{{ __('Scannez ce QR code avec votre application, puis saisissez le code affiché.') }}</p>
                <div class="mt-4 inline-block rounded-lg bg-surface p-3 ring-1 ring-line">{!! $user->twoFactorQrCodeSvg() !!}</div>
                <p class="mt-2 text-xs text-muted">{{ __('Clé manuelle :') }} <span class="font-mono">{{ decrypt($user->two_factor_secret) }}</span></p>
                <form method="POST" action="{{ route('two-factor.confirm') }}" class="mt-4 flex gap-2">
                    @csrf
                    <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="input" placeholder="123456" required>
                    <button class="btn-primary">{{ __('Confirmer') }}</button>
                </form>
                @error('code', 'confirmTwoFactorAuthentication')<p class="error">{{ $message }}</p>@enderror
            @else
                <form method="POST" action="{{ route('two-factor.enable') }}" class="mt-4">
                    @csrf
                    <button class="btn-primary">{{ __('Activer') }}</button>
                </form>
            @endif
        </section>

        {{-- Passkeys (WebAuthn) --}}
        <section class="card">
            <h2 class="text-lg font-semibold">{{ __('Passkeys') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('Connexion avec l’empreinte digitale, le visage ou le code de votre appareil. Impossible à hameçonner.') }}</p>
            <ul class="mt-4 divide-y divide-line">
                @forelse ($passkeys as $passkey)
                    <li class="flex items-center justify-between py-3 text-sm">
                        <span>{{ $passkey->name }} <span class="text-muted">· {{ $passkey->last_used_at ? __('utilisée :when', ['when' => $passkey->last_used_at->diffForHumans()]) : __('jamais utilisée') }}</span></span>
                        <form method="POST" action="{{ route('passkey.destroy', $passkey) }}" data-confirm="{{ __('Supprimer cette passkey ?') }}">
                            @csrf @method('DELETE')
                            <button class="btn-link text-red-600">{{ __('Supprimer') }}</button>
                        </form>
                    </li>
                @empty
                    <li class="py-3 text-sm text-muted">{{ __('Aucune passkey.') }}</li>
                @endforelse
            </ul>
            <form class="mt-4 flex gap-2" data-passkey-register data-error="#passkey-error">
                <input name="name" class="input" placeholder="{{ __('Nom (ex. MacBook)') }}" maxlength="60">
                <button class="btn-primary shrink-0">{{ __('Ajouter') }}</button>
            </form>
            <p id="passkey-error" class="error" hidden></p>
        </section>

        <section class="card">
            <h2 class="text-lg font-semibold">{{ __('Mot de passe') }}</h2>
            <form method="POST" action="{{ route('user-password.update') }}" class="mt-4 space-y-4">
                @csrf @method('PUT')
                <div>
                    <label for="current_password" class="label">{{ __('Mot de passe actuel') }}</label>
                    <input id="current_password" name="current_password" type="password" class="input" autocomplete="current-password" required>
                    @error('current_password', 'updatePassword')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="new_password" class="label">{{ __('Nouveau mot de passe') }}</label>
                    <input id="new_password" name="password" type="password" class="input" autocomplete="new-password" minlength="12" required>
                    @error('password', 'updatePassword')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation" class="label">{{ __('Confirmation') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="input" autocomplete="new-password" required>
                </div>
                <button class="btn-primary">{{ __('Changer le mot de passe') }}</button>
            </form>
        </section>

        <section class="card lg:col-span-2">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-semibold">{{ __('Sessions actives') }}</h2>
                <form method="POST" action="{{ route('sessions.destroy-others') }}" data-confirm="{{ __('Déconnecter tous les autres appareils ?') }}">
                    @csrf @method('DELETE')
                    <button class="btn-secondary">{{ __('Déconnecter les autres appareils') }}</button>
                </form>
            </div>
            <ul class="divide-y divide-line">
                @foreach ($sessions as $session)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                        <span>
                            {{ $session->device }}
                            @if ($session->current)<span class="badge ml-2 bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200">{{ __('Cet appareil') }}</span>@endif
                            <span class="block text-muted">{{ __('IP') }} {{ $session->ip }} · actif {{ $session->last_activity->diffForHumans() }}</span>
                        </span>
                        @unless ($session->current)
                            <form method="POST" action="{{ route('sessions.destroy', $session->id) }}">
                                @csrf @method('DELETE')
                                <button class="btn-link text-red-600">{{ __('Déconnecter') }}</button>
                            </form>
                        @endunless
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="card lg:col-span-2">
            <h2 class="mb-4 text-lg font-semibold">{{ __('Journal de sécurité') }}</h2>
            <ul class="divide-y divide-line text-sm">
                @forelse ($events as $event)
                    <li @class(['flex flex-wrap justify-between gap-2 py-2.5', 'text-red-700' => in_array($event->type, ['login_failed', 'login_new_device', 'mfa_disabled'], true)])>
                        <span>{{ $event->label() }}@if (! empty($event->meta['asset'])) · {{ $event->meta['asset'] }}@endif</span>
                        <span class="text-muted">{{ $event->device }} · {{ $event->ip }} · {{ $event->created_at->setTimezone($user->timezone)->isoFormat('LLL') }}</span>
                    </li>
                @empty
                    <li class="py-3 text-muted">{{ __('Aucun événement.') }}</li>
                @endforelse
            </ul>
            <p class="mt-3 text-xs text-muted">{{ __('Les 30 derniers événements. L’export complet est disponible dans « Mes données et mon compte ». Conservé un an.') }}</p>
        </section>
    </div>
</x-layouts.app>
