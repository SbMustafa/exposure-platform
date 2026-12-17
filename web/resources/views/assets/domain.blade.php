<x-layouts.app :title="$asset->display_value">
    <a href="{{ route('assets.index') }}" class="btn-link">← {{ __('Éléments surveillés') }}</a>

    <div class="mt-4 mb-8 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ $asset->display_value }}</h1>
            <p class="text-muted">{{ $asset->status->label() }}
                @if ($asset->isVerified() && $asset->verification_method) · {{ __('preuve :method', ['method' => __('verification_'.$asset->verification_method)]) }} @endif
                @if ($asset->last_scanned_at) · {{ __('analysé :when', ['when' => $asset->last_scanned_at->diffForHumans()]) }} @endif
            </p>
        </div>
        @if ($asset->isVerified())
            <div class="flex gap-2">
                <a href="{{ route('findings.index') }}" class="btn-secondary">{{ trans_choice(':count problème ouvert|:count problèmes ouverts', $openCount) }}</a>
                <form method="POST" action="{{ route('assets.scan', $asset) }}">@csrf<button class="btn-primary">{{ __('Analyser') }}</button></form>
            </div>
        @endif
    </div>

    @unless ($asset->isVerified())
        <section class="card">
            <h2 class="text-lg font-semibold">{{ __('Prouvez que ce domaine vous appartient') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('Une seule des trois méthodes suffit. Tant que la preuve n’est pas faite, nous n’analysons rien.') }}</p>
            @error('verification')<p class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror

            <div class="mt-6 grid gap-6 lg:grid-cols-3">
                <div class="rounded-lg border border-line-strong p-4">
                    <h3 class="font-semibold">1. {{ __('Enregistrement DNS (recommandé)') }}</h3>
                    <p class="mt-2 text-sm text-muted">{{ __('Ajoutez cet enregistrement TXT à la racine de votre domaine, chez votre hébergeur DNS :') }}</p>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div><dt class="text-muted">{{ __('Type') }}</dt><dd class="font-mono">TXT</dd></div>
                        <div><dt class="text-muted">{{ __('Nom') }}</dt><dd class="font-mono">@ ({{ $asset->value }})</dd></div>
                        <div><dt class="text-muted">{{ __('Valeur') }}</dt><dd class="break-all rounded bg-surface-muted p-2 font-mono">{{ $txtValue }}</dd></div>
                    </dl>
                    <form method="POST" action="{{ route('assets.domains.verify', $asset) }}" class="mt-4">
                        @csrf <input type="hidden" name="method" value="dns">
                        <button class="btn-primary w-full">{{ __('Vérifier le DNS') }}</button>
                    </form>
                    <p class="mt-2 text-xs text-muted">{{ __('Gardez cet enregistrement : s’il disparaît, les analyses s’arrêtent.') }}</p>
                </div>

                <div class="rounded-lg border border-line-strong p-4">
                    <h3 class="font-semibold">2. {{ __('Fichier sur le site') }}</h3>
                    <p class="mt-2 text-sm text-muted">{{ __('Publiez un fichier texte à cette adresse, contenant uniquement le code :') }}</p>
                    <p class="mt-3 break-all rounded bg-surface-muted p-2 font-mono text-sm">https://{{ $asset->value }}{{ $filePath }}</p>
                    <p class="mt-2 break-all rounded bg-surface-muted p-2 font-mono text-sm">{{ $asset->verification_token }}</p>
                    <form method="POST" action="{{ route('assets.domains.verify', $asset) }}" class="mt-4">
                        @csrf <input type="hidden" name="method" value="file">
                        <button class="btn-secondary w-full">{{ __('Vérifier le fichier') }}</button>
                    </form>
                </div>

                <div class="rounded-lg border border-line-strong p-4">
                    <h3 class="font-semibold">3. {{ __('Email à une adresse d’administration') }}</h3>
                    <p class="mt-2 text-sm text-muted">{{ __('Nous envoyons un lien de confirmation à l’une de ces adresses du domaine :') }}</p>
                    <form method="POST" action="{{ route('assets.domains.verify', $asset) }}" class="mt-3 space-y-3">
                        @csrf <input type="hidden" name="method" value="email">
                        @foreach ($mailboxes as $box)
                            <label class="flex items-center gap-2 text-sm"><input type="radio" name="mailbox" value="{{ $box }}" @checked($loop->first)> <span class="font-mono">{{ $box }}@{{ $asset->value }}</span></label>
                        @endforeach
                        <button class="btn-secondary w-full">{{ __('Envoyer le lien') }}</button>
                    </form>
                </div>
            </div>
        </section>
    @else
        @if ($scanning)
            <p class="mb-6 rounded-lg bg-brand-50 p-4 text-sm text-brand-900">{{ __('Analyse en cours (quelques minutes). La page se mettra à jour toute seule.') }}</p>
        @endif

        @if ($snapshot)
            <div class="grid gap-6 lg:grid-cols-3">
                <section class="card">
                    <h2 class="mb-3 font-semibold">{{ __('Sécurité email') }}</h2>
                    @if ($snapshot['email_grade'])
                        <p class="text-4xl font-bold grade-{{ $snapshot['email_grade'] }}">{{ $snapshot['email_grade'] }}</p>
                    @endif
                    <dl class="mt-4 space-y-2 text-sm">
                        <div><dt class="text-muted">SPF</dt><dd class="break-all font-mono text-xs">{{ $snapshot['email']['spf'] ?? __('absent') }}</dd></div>
                        <div><dt class="text-muted">DMARC</dt><dd class="break-all font-mono text-xs">{{ $snapshot['email']['dmarc'] ?? __('absent') }}</dd></div>
                        <div><dt class="text-muted">DKIM</dt><dd class="text-xs">{{ ($snapshot['email']['dkim_selectors'] ?? []) ? implode(', ', $snapshot['email']['dkim_selectors']) : __('aucun sélecteur courant trouvé') }}</dd></div>
                        <div><dt class="text-muted">MX</dt><dd class="text-xs">{{ implode(', ', $snapshot['email']['mx'] ?? []) ?: __('aucun') }}</dd></div>
                    </dl>
                </section>

                <section class="card">
                    <h2 class="mb-3 font-semibold">{{ __('Domaine et certificat') }}</h2>
                    <dl class="space-y-2 text-sm">
                        <div><dt class="text-muted">{{ __('Expiration du domaine') }}</dt><dd>{{ ! empty($snapshot['expiry']['expires_at']) ? \Carbon\Carbon::parse($snapshot['expiry']['expires_at'])->isoFormat('LL') : '—' }}</dd></div>
                        <div><dt class="text-muted">{{ __('Registrar') }}</dt><dd>{{ $snapshot['expiry']['registrar'] ?? '—' }}</dd></div>
                        <div><dt class="text-muted">DNSSEC</dt><dd>{{ $snapshot['dnssec'] === true ? __('activé') : ($snapshot['dnssec'] === false ? __('désactivé') : '—') }}</dd></div>
                        @if ($snapshot['tls'])
                            <div><dt class="text-muted">{{ __('Certificat HTTPS') }} ({{ $snapshot['tls']['host'] }})</dt>
                                <dd>{{ $snapshot['tls']['valid'] ? __('valide') : __('invalide') }} · {{ __('expire dans :days jours', ['days' => $snapshot['tls']['days_left']]) }} · {{ $snapshot['tls']['protocol'] }}</dd></div>
                        @endif
                        @if (! empty($snapshot['http']['tech']))
                            <div><dt class="text-muted">{{ __('Technologies détectées') }}</dt><dd>{{ collect($snapshot['http']['tech'])->pluck('value')->implode(', ') }}</dd></div>
                        @endif
                    </dl>
                </section>

                <section class="card">
                    <h2 class="mb-3 font-semibold">{{ __('Exposition') }}</h2>
                    <dl class="space-y-2 text-sm">
                        <div><dt class="text-muted">{{ __('Sous-domaines publics') }}</dt><dd>{{ count($snapshot['subdomains']) }}</dd></div>
                        <div><dt class="text-muted">{{ __('Adresses IP analysées') }}</dt><dd>{{ count($snapshot['hosts']) }}</dd></div>
                        <div><dt class="text-muted">{{ __('Domaines sosies avec serveur mail') }}</dt><dd>{{ count($snapshot['lookalikes_mx']) }}</dd></div>
                    </dl>
                    @if (! empty($snapshot['errors']))
                        <p class="mt-4 text-xs text-amber-700">{{ __('Contrôles indisponibles lors de cette analyse : :checks. Ils seront refaits à la prochaine.', ['checks' => implode(', ', $snapshot['errors'])]) }}</p>
                    @endif
                </section>

                <section class="card lg:col-span-2">
                    <h2 class="mb-3 font-semibold">{{ __('Sous-domaines') }}</h2>
                    <div class="max-h-96 overflow-y-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="text-muted"><tr><th class="py-1 pr-4">{{ __('Nom') }}</th><th class="py-1 pr-4">IP / CNAME</th><th class="py-1">{{ __('État') }}</th></tr></thead>
                            <tbody class="divide-y divide-line">
                                @forelse ($snapshot['subdomains'] as $s)
                                    <tr><td class="py-1.5 pr-4 font-mono text-xs">{{ $s['name'] }}</td><td class="py-1.5 pr-4 font-mono text-xs">{{ $s['cname'] ?? implode(', ', $s['ips']) }}</td><td class="py-1.5 text-xs">{{ $s['status'] }}</td></tr>
                                @empty
                                    <tr><td colspan="3" class="py-3 text-muted">{{ __('Aucun sous-domaine trouvé dans les certificats publics.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card">
                    <h2 class="mb-3 font-semibold">{{ __('Ports ouverts') }}</h2>
                    <ul class="space-y-2 text-sm">
                        @forelse ($snapshot['hosts'] as $h)
                            <li><span class="font-mono text-xs">{{ $h['ip'] }}</span>@if (in_array('cdn', $h['tags'], true)) <span class="badge bg-surface-muted text-muted">CDN</span>@endif
                                <span class="block text-xs text-muted">{{ implode(', ', $h['ports']) ?: '—' }}</span></li>
                        @empty
                            <li class="text-muted">{{ __('Aucune donnée.') }}</li>
                        @endforelse
                    </ul>
                </section>
            </div>
            <p class="mt-4 text-xs text-muted">{{ __('Inventaire du :date.', ['date' => $snapshotAt->isoFormat('LLL')]) }}</p>
        @elseif (! $scanning)
            <p class="card text-muted">{{ __('Aucune analyse pour l’instant.') }}</p>
        @endif
    @endunless
</x-layouts.app>
