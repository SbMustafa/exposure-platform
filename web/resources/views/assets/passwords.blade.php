<x-layouts.app :title="__('Mots de passe retrouvés')">
    <nav class="mb-4 flex items-center gap-1 text-sm text-muted">
        <a href="{{ route('assets.show', $asset) }}" class="hover:text-brand-700">{{ $asset->display_value }}</a>
        <x-icon name="chevron" class="h-3 w-3" />
        <span class="text-ink">{{ __('Mots de passe retrouvés') }}</span>
    </nav>

    <h1 class="text-2xl font-bold">{{ __('Mots de passe retrouvés') }}</h1>
    <p class="mt-1 mb-6 max-w-2xl text-sm text-muted">{{ __('Mots de passe associés à :email dans des fuites. Réservé à votre propre compte. Ils ne sont jamais conservés par la plateforme et chaque affichage est enregistré dans votre journal de sécurité.', ['email' => $asset->display_value]) }}</p>

    @if ($simulated)
        <div class="mb-6 rounded-lg bg-amber-50 p-3 text-sm text-amber-800 ring-1 ring-amber-200">{{ __('Mode démonstration : ces mots de passe sont fictifs (aucun fournisseur de mots de passe configuré).') }}</div>
    @endif

    @if ($entries->isEmpty())
        <div class="card text-muted">{{ __('Aucun mot de passe en clair trouvé pour cette adresse chez le fournisseur.') }}</div>
    @else
        @if ($revealed)
            <div class="mb-4 flex items-center gap-2 rounded-lg bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-200">
                <x-icon name="alert" class="h-4 w-4 shrink-0" />
                {{ __('Mots de passe affichés en clair. Ne les réutilisez nulle part et changez-les partout où ils servent encore.') }}
            </div>
        @endif
        <div class="card p-0">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-line-strong text-xs uppercase tracking-wide text-muted">
                    <tr><th class="px-6 py-2">{{ __('Mot de passe') }}</th><th class="px-6 py-2">{{ __('Source') }}</th><th class="px-6 py-2">{{ __('Vu la dernière fois') }}</th></tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($entries as $e)
                        <tr>
                            <td class="px-6 py-3 font-mono {{ $revealed ? 'text-red-700' : '' }}" style="user-select: {{ $revealed ? 'all' : 'none' }}">{{ $e['display'] }}</td>
                            <td class="px-6 py-3 text-muted">{{ $e['source'] ?? '—' }}</td>
                            <td class="px-6 py-3 text-muted">{{ $e['last_seen'] ? \Carbon\Carbon::parse($e['last_seen'])->isoFormat('LL') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex gap-3">
            @unless ($revealed)
                <form method="POST" action="{{ route('assets.passwords.reveal', $asset) }}" data-confirm="{{ __('Afficher les mots de passe en clair ? Cet affichage est enregistré.') }}">
                    @csrf
                    <button class="btn-danger"><x-icon name="eye" class="h-4 w-4" /> {{ __('Révéler en clair') }}</button>
                </form>
            @else
                <a href="{{ route('assets.passwords', $asset) }}" class="btn-secondary">{{ __('Masquer à nouveau') }}</a>
            @endunless
        </div>
    @endif
</x-layouts.app>
