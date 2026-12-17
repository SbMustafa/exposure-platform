<x-layouts.app :title="__('Mandat de suppression')">
    <div class="mx-auto max-w-2xl">
        <h1 class="mb-1 text-2xl font-bold">{{ __('Mandat de suppression RGPD') }}</h1>
        <p class="mb-6 text-sm text-muted">{{ __('Avant d’envoyer la moindre demande en votre nom, nous avons besoin de votre autorisation écrite.') }}</p>

        <div class="card space-y-4">
            <p class="text-sm">{{ $scope }}</p>

            @if ($mandate)
                <div class="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                    {{ __('Mandat actif, signé le :date (version :v).', ['date' => $mandate->signed_at->isoFormat('LL'), 'v' => $mandate->version]) }}
                </div>
                <div class="flex gap-3">
                    <a href="{{ route('removal.index') }}" class="btn-primary">{{ __('Aller au suivi') }}</a>
                    <form method="POST" action="{{ route('removal.mandate.revoke') }}" data-confirm="{{ __('Révoquer le mandat ? Les demandes en cours ne seront plus suivies en votre nom.') }}">
                        @csrf @method('DELETE')
                        <button class="btn-danger">{{ __('Révoquer le mandat') }}</button>
                    </form>
                </div>
            @else
                <form method="POST" action="{{ route('removal.mandate.sign') }}" class="space-y-4">
                    @csrf
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="accept" value="1" class="mt-0.5 rounded border-line-strong" required>
                        <span>{{ __('Je lis, je comprends et j’accepte de donner ce mandat. Je peux le révoquer à tout moment.') }}</span>
                    </label>
                    @error('accept')<p class="error">{{ $message }}</p>@enderror
                    <button class="btn-primary">{{ __('Signer le mandat') }}</button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.app>
