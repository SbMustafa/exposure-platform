<x-layouts.app title="{{ __('Éléments surveillés') }}">
    @php
        $icons = ['email' => 'mail', 'phone' => 'phone', 'username' => 'eye', 'domain' => 'globe'];
        $chip = ['email' => 'bg-brand-50 text-brand-700', 'phone' => 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400', 'username' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400', 'domain' => 'bg-sky-50 text-sky-600 dark:bg-sky-500/15 dark:text-sky-400'];
        // Which "add" tabs to offer, in order.
        $tabs = array_values(array_filter([
            $limit > 0 ? ['email', __('Email'), 'mail'] : null,
            ['phone', __('Téléphone'), 'phone'],
            $usernameLimit > 0 ? ['username', __('Nom d’utilisateur'), 'eye'] : null,
            $domainLimit > 0 ? ['domain', __('Domaine'), 'globe'] : null,
        ]));
        $errorTab = $errors->has('email') ? 'email' : ($errors->has('phone') ? 'phone' : ($errors->has('username') ? 'username' : ($errors->has('domain') ? 'domain' : null)));
        $active = $errorTab ?? ($tabs[0][0] ?? null);
    @endphp

    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">{{ __('Éléments surveillés') }}</h1>
            <p class="mt-1 text-sm text-muted">{{ __('Vos adresses, numéros, noms d’utilisateur et domaines sous surveillance.') }}</p>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-5">
        {{-- List --}}
        <section class="lg:col-span-3">
            @forelse ($assets as $asset)
                @php($type = $asset->type->value)
                @php($linkable = in_array($asset->type, [\App\Enums\AssetType::Domain, \App\Enums\AssetType::Username], true) || $asset->isVerified())
                <div class="mb-3 flex flex-wrap items-center gap-3 rounded-2xl border border-line bg-surface p-4 transition hover:border-brand-200 hover:shadow-sm">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $chip[$type] ?? 'bg-surface-muted text-muted' }}">
                        <x-icon :name="$icons[$type] ?? 'shield'" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0 flex-1">
                        @if ($linkable)
                            <a href="{{ route('assets.show', $asset) }}" class="font-semibold hover:text-brand-600">{{ $asset->display_value }}</a>
                        @else
                            <p class="font-semibold">{{ $asset->display_value }}</p>
                        @endif
                        <p class="text-xs text-muted">
                            {{ $asset->type->label() }} ·
                            @if ($asset->isVerified())
                                @if ($asset->open_findings_count)<span class="font-medium text-red-600 dark:text-red-400">{{ trans_choice(':count problème|:count problèmes', $asset->open_findings_count) }}</span>
                                @else<span class="text-emerald-600 dark:text-emerald-400">{{ __('rien à signaler') }}</span>@endif
                            @else
                                <span class="text-amber-600 dark:text-amber-400">{{ $asset->status->label() }}</span>
                            @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($asset->isVerified())
                            @if ($canScan)<form method="POST" action="{{ route('assets.scan', $asset) }}">@csrf<button class="btn-secondary px-3 py-2" title="{{ __('Analyser') }}"><x-icon name="refresh" class="h-4 w-4" /></button></form>@endif
                        @elseif (in_array($asset->type, [\App\Enums\AssetType::Domain, \App\Enums\AssetType::Username], true))
                            <a href="{{ route('assets.show', $asset) }}" class="btn-secondary">{{ $asset->type === \App\Enums\AssetType::Domain ? __('Vérifier le domaine') : __('Vérifier') }}</a>
                        @elseif ($canScan)
                            <form method="POST" action="{{ route('assets.attest', $asset) }}" class="flex items-center gap-2">
                                @csrf
                                <label class="flex items-center gap-1.5 text-xs text-muted"><input type="checkbox" name="attest" value="1" class="rounded border-line-strong" required> {{ __('À moi') }}</label>
                                <button class="btn-secondary">{{ __('Analyser') }}</button>
                            </form>
                        @endif
                        @if ($canManage && ! (! $workspace->isOrganization() && $asset->value_hash === \App\Support\LookupHash::email(auth()->user()->email)))
                            <form method="POST" action="{{ route('assets.destroy', $asset) }}" data-confirm="{{ __('Retirer cet élément ? Ses résultats seront supprimés.') }}">
                                @csrf @method('DELETE')
                                <button class="flex h-9 w-9 items-center justify-center rounded-lg text-faint transition hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-500/10" title="{{ __('Retirer') }}"><x-icon name="trash" class="h-4 w-4" /></button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-line-strong bg-surface p-10 text-center">
                    <span class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-brand-50 text-brand-600"><x-icon name="shield" class="h-6 w-6" /></span>
                    <p class="font-medium">{{ __('Rien sous surveillance pour l’instant') }}</p>
                    <p class="mt-1 text-sm text-muted">{{ __('Ajoutez un premier élément à droite pour lancer votre première analyse.') }}</p>
                </div>
            @endforelse
        </section>

        {{-- Add panel --}}
        @if ($canManage && $tabs)
            <section class="lg:col-span-2">
                <div class="overflow-hidden rounded-2xl border border-line bg-surface shadow-sm" data-tabs>
                    <div class="border-b border-line bg-gradient-to-br from-brand-500 to-brand-700 px-5 py-4 text-white">
                        <div class="flex items-center gap-2 font-semibold"><x-icon name="plus" class="h-5 w-5" /> {{ __('Ajouter un élément') }}</div>
                        <div class="mt-3 flex flex-wrap gap-1">
                            @foreach ($tabs as [$key, $label, $icon])
                                <button type="button" data-tab="{{ $key }}" aria-selected="{{ $active === $key ? 'true' : 'false' }}"
                                        class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium text-white/80 transition hover:bg-white/10 aria-selected:bg-white aria-selected:text-brand-700">
                                    <x-icon :name="$icon" class="h-4 w-4" /> {{ $label }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="p-5">
                        @if ($limit > 0)
                            <div data-panel="email" @if ($active !== 'email') hidden @endif>
                                <form method="POST" action="{{ route('assets.store') }}" class="space-y-4">
                                    @csrf
                                    <x-field name="email" :label="__('Adresse email')" type="email" placeholder="vous@exemple.fr" required />
                                    <label class="flex items-start gap-2 text-sm text-muted">
                                        <input type="checkbox" name="attest" value="1" class="mt-0.5 rounded border-line-strong" required>
                                        <span>{{ __('Je certifie que cette adresse est la mienne.') }}</span>
                                    </label>
                                    @error('attest')<p class="error">{{ $message }}</p>@enderror
                                    <button class="btn-primary w-full">{{ __('Ajouter et analyser') }}</button>
                                    <p class="text-center text-xs text-faint">{{ __(':used / :limit adresses utilisées.', ['used' => $assets->where('type', \App\Enums\AssetType::Email)->count(), 'limit' => $limit]) }}</p>
                                </form>
                            </div>
                        @endif

                        <div data-panel="phone" @if ($active !== 'phone') hidden @endif>
                            <form method="POST" action="{{ route('assets.phones.store') }}" class="space-y-4">
                                @csrf
                                <x-field name="phone" :label="__('Numéro')" placeholder="+33 6 12 34 56 78" required :hint="__('Pour retrouver les fuites liées à votre numéro.')" />
                                <label class="flex items-start gap-2 text-sm text-muted">
                                    <input type="checkbox" name="attest" value="1" class="mt-0.5 rounded border-line-strong" required>
                                    <span>{{ __('Je certifie que ce numéro est le mien.') }}</span>
                                </label>
                                @error('attest')<p class="error">{{ $message }}</p>@enderror
                                <button class="btn-primary w-full">{{ __('Ajouter et analyser') }}</button>
                            </form>
                        </div>

                        @if ($usernameLimit > 0)
                            <div data-panel="username" @if ($active !== 'username') hidden @endif>
                                <form method="POST" action="{{ route('assets.usernames.store') }}" class="space-y-4">
                                    @csrf
                                    <x-field name="username" :label="__('Nom d’utilisateur')" placeholder="jdupont" required maxlength="39" autocomplete="username" :hint="__('Pour retrouver vos comptes oubliés sur une trentaine de services.')" />
                                    <label class="flex items-start gap-2 text-sm text-muted">
                                        <input type="checkbox" name="attest" value="1" class="mt-0.5 rounded border-line-strong" required>
                                        <span>{{ __('Je certifie que ce nom d’utilisateur est le mien.') }}</span>
                                    </label>
                                    @error('attest')<p class="error">{{ $message }}</p>@enderror
                                    <button class="btn-primary w-full">{{ __('Ajouter') }}</button>
                                </form>
                            </div>
                        @endif

                        @if ($domainLimit > 0)
                            <div data-panel="domain" @if ($active !== 'domain') hidden @endif>
                                <form method="POST" action="{{ route('assets.domains.store') }}" class="space-y-4">
                                    @csrf
                                    <x-field name="domain" :label="__('Domaine')" placeholder="exemple.fr" required :hint="__('Email, sous-domaines, certificats, services exposés, domaines sosies.')" />
                                    <button class="btn-primary w-full">{{ __('Ajouter') }}</button>
                                    <p class="text-center text-xs text-faint">{{ __(':used / :limit domaines utilisés.', ['used' => $assets->where('type', \App\Enums\AssetType::Domain)->count(), 'limit' => $domainLimit]) }}</p>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>

                @if ($domainLimit === 0 && ! $workspace->isOrganization())
                    <div class="mt-4 rounded-2xl border border-line bg-surface p-5">
                        <div class="flex items-center gap-2 font-semibold"><x-icon name="building" class="h-5 w-5 text-brand-600" /> {{ __('Vous gérez une entreprise ?') }}</div>
                        <p class="mt-1 text-sm text-muted">{{ __('Domaines, adresses des salariés, équipe et rapports dans un espace séparé.') }}</p>
                        <a href="{{ route('org.create') }}" class="btn-secondary mt-3 w-full">{{ __('Créer une organisation') }}</a>
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>
