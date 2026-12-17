<x-layouts.app :title="__('Accès du support')">
    <h1 class="mb-4 text-2xl font-bold">{{ __('Paramètres') }}</h1>
    @include('settings._nav')
    <p class="mb-6 max-w-3xl text-muted">{{ __('Le support ne voit jamais vos éléments ni vos résultats sans votre accord. Un accès accepté dure 24 heures, chaque consultation est enregistrée, et vous pouvez le révoquer à tout moment.') }}</p>
    <div class="card p-0">
        <ul class="divide-y divide-line">
            @forelse ($grants as $g)
                <li class="flex flex-wrap items-center gap-3 px-6 py-4 text-sm">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium">« {{ $g->reason }} »</p>
                        <p class="text-muted">{{ $g->staff?->name }} · {{ $g->created_at->diffForHumans() }} ·
                            {{ $g->isActive() ? __('accès actif jusqu’au :date', ['date' => $g->expires_at->isoFormat('LLL')]) : ($g->isPending() ? __('en attente de votre réponse') : ($g->denied_at ? __('refusé') : __('terminé'))) }}</p>
                    </div>
                    @if ($g->isPending())
                        <form method="POST" action="{{ route('support-access.decide', $g) }}">@csrf<input type="hidden" name="decision" value="approve"><button class="btn-primary">{{ __('Accepter pour 24 h') }}</button></form>
                        <form method="POST" action="{{ route('support-access.decide', $g) }}">@csrf<input type="hidden" name="decision" value="deny"><button class="btn-secondary">{{ __('Refuser') }}</button></form>
                    @elseif ($g->isActive())
                        <form method="POST" action="{{ route('support-access.decide', $g) }}">@csrf<input type="hidden" name="decision" value="revoke"><button class="btn-danger">{{ __('Révoquer') }}</button></form>
                    @endif
                </li>
            @empty
                <li class="px-6 py-8 text-center text-muted">{{ __('Aucune demande.') }}</li>
            @endforelse
        </ul>
    </div>
</x-layouts.app>
