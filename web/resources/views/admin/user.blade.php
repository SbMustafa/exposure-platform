<x-layouts.app :title="$user->email">
    @include('admin._nav')
    <a href="{{ route('admin.users') }}" class="btn-link">← {{ __('Comptes') }}</a>
    <div class="mt-4 grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <h2 class="text-lg font-semibold">{{ $user->name }} · {{ $user->email }}</h2>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-muted">{{ __('Inscription') }}</dt><dd>{{ $user->created_at->isoFormat('LLL') }}</dd></div>
                <div><dt class="text-muted">{{ __('Email confirmé') }}</dt><dd>{{ $user->email_verified_at ? __('oui') : __('non') }}</dd></div>
                <div><dt class="text-muted">{{ __('Offre') }}</dt><dd>{{ __('plan_'.app(\App\Services\Plans::class)->of($user)) }}</dd></div>
                <div><dt class="text-muted">{{ __('Double authentification') }}</dt><dd>{{ $user->hasTwoFactorEnabled() ? __('oui') : __('non') }}</dd></div>
                <div><dt class="text-muted">{{ __('Éléments / problèmes') }}</dt><dd>{{ $user->assets_count }} / {{ $user->findings_count }}</dd></div>
                <div><dt class="text-muted">{{ __('Organisations') }}</dt><dd>{{ $organizations->pluck('name')->implode(', ') ?: '—' }}</dd></div>
                @if ($user->suspended_at)<div class="col-span-2 text-red-700">{{ __('Suspendu le :date : :reason', ['date' => $user->suspended_at->isoFormat('LLL'), 'reason' => $user->suspension_reason]) }}</div>@endif
            </dl>
        </section>

        <div class="space-y-6">
            @if (auth()->user()->isSuperAdmin() && ! $user->staff_role)
                <section class="card">
                    @if ($user->suspended_at)
                        <form method="POST" action="{{ route('admin.user.unsuspend', $user) }}">@csrf<button class="btn-secondary w-full">{{ __('Réactiver le compte') }}</button></form>
                    @else
                        <form method="POST" action="{{ route('admin.user.suspend', $user) }}" class="space-y-2" data-confirm="{{ __('Suspendre ce compte ? Il sera déconnecté partout.') }}">
                            @csrf
                            <input name="reason" class="input" placeholder="{{ __('Motif (abus, demande du client…)') }}" required minlength="5">
                            <button class="btn-danger w-full">{{ __('Suspendre') }}</button>
                        </form>
                    @endif
                </section>
            @endif

            <section class="card text-sm">
                <h2 class="mb-2 font-semibold">{{ __('Accès aux données du client') }}</h2>
                @if ($grant?->isActive())
                    <p class="text-emerald-700">{{ __('Accès accordé jusqu’au :date.', ['date' => $grant->expires_at->isoFormat('LLL')]) }}</p>
                @elseif ($grant?->isPending())
                    <p class="text-amber-700">{{ __('Demande en attente de la réponse du client.') }}</p>
                @else
                    <p class="mb-3 text-muted">{{ __('Les éléments et résultats du client ne sont visibles qu’avec son accord, pour 24 heures.') }}</p>
                    @unless ($user->staff_role)
                        <form method="POST" action="{{ route('admin.user.access', $user) }}" class="space-y-2">
                            @csrf
                            <input name="reason" class="input" placeholder="{{ __('Raison (visible par le client)') }}" required minlength="10">
                            @error('reason')<p class="error">{{ $message }}</p>@enderror
                            <button class="btn-secondary w-full">{{ __('Demander l’accès') }}</button>
                        </form>
                    @endunless
                @endif
            </section>
        </div>

        @if ($grant?->isActive())
            <section class="card lg:col-span-3">
                <h2 class="mb-3 font-semibold">{{ __('Éléments surveillés') }}</h2>
                <ul class="text-sm">@foreach ($assets as $a)<li>{{ $a->type->label() }} · {{ $a->display_value }} · {{ $a->status->label() }}</li>@endforeach</ul>
                <h2 class="mt-6 mb-3 font-semibold">{{ __('Problèmes ouverts') }}</h2>
                <ul class="space-y-1 text-sm">@foreach ($findings as $f)<li><x-severity :severity="$f->severity" /> {{ $f->localizedTitle() }} <span class="text-muted">· {{ $f->asset?->display_value }}</span></li>@endforeach</ul>
                <p class="mt-4 text-xs text-muted">{{ __('Lecture seule. Cette consultation est enregistrée dans le journal du personnel.') }}</p>
            </section>
        @endif
    </div>
</x-layouts.app>
