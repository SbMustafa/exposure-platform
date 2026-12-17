<x-layouts.app :title="$asset->display_value">
    <a href="{{ route('assets.index') }}" class="btn-link">← {{ __('Éléments surveillés') }}</a>
    <div class="mt-4 mb-8 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ $asset->display_value }}</h1>
            <p class="text-muted">{{ __('Nom d’utilisateur') }} · {{ $asset->status->label() }}
                @if ($lastScan) · {{ __(':count sites vérifiés', ['count' => $lastScan->stats['sites_checked'] ?? 0]) }} · {{ __('analysé :when', ['when' => $lastScan->finished_at?->diffForHumans()]) }}@endif
            </p>
        </div>
        @if ($asset->isVerified())
            <div class="flex gap-2">
                <a href="{{ route('accounts.index') }}" class="btn-secondary">{{ __('Mes comptes') }}</a>
                <form method="POST" action="{{ route('assets.scan', $asset) }}">@csrf<button class="btn-primary">{{ __('Analyser') }}</button></form>
            </div>
        @endif
    </div>

    @unless ($asset->isVerified())
        <section class="card mb-6 max-w-2xl">
            <h2 class="font-semibold">{{ __('La recherche n’a pas encore été lancée') }}</h2>
            <form method="POST" action="{{ route('assets.attest', $asset) }}" class="mt-4 space-y-4">
                @csrf
                <label class="flex items-start gap-2 text-sm text-ink">
                    <input type="checkbox" name="attest" value="1" class="mt-0.5 rounded border-line-strong" required>
                    <span>{{ __('Je certifie que ce nom d’utilisateur est le mien. Rechercher les comptes d’une autre personne est interdit.') }}</span>
                </label>
                @error('attest')<p class="error">{{ $message }}</p>@enderror
                <button class="btn-primary">{{ __('Lancer la recherche') }}</button>
            </form>
        </section>
    @endunless
        @if ($scanning)<p class="mb-6 rounded-lg bg-brand-50 p-4 text-sm text-brand-900">{{ __('Recherche des comptes en cours… la page se mettra à jour toute seule.') }}</p>@endif
        <section class="card p-0">
            <ul class="divide-y divide-line">
                @forelse ($accounts as $f)
                    <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                        <span class="flex-1 font-medium">{{ $f->evidence['site'] ?? '?' }} <span class="text-sm font-normal text-muted">· {{ __('category_'.($f->evidence['category'] ?? 'other')) }} · {{ $f->status->label() }}</span></span>
                        <a href="{{ route('findings.show', $f) }}" class="btn-link">{{ __('Détail') }}</a>
                    </li>
                @empty
                    <li class="px-6 py-8 text-center text-muted">
                        @if ($scanning) {{ __('Recherche en cours…') }}
                        @elseif ($lastScan) {{ __('Aucun profil public trouvé à ce nom.') }}
                        @else {{ __('Aucune recherche effectuée pour l’instant.') }}
                        @endif
                    </li>
                @endforelse
            </ul>
        </section>
        <p class="mt-3 text-xs text-muted">{{ __('Un même nom peut appartenir à quelqu’un d’autre sur un service : marquez ces résultats comme faux positifs. Certains réseaux (Instagram, X, TikTok, Facebook) bloquent ces vérifications et ne sont pas couverts.') }}</p>
</x-layouts.app>
