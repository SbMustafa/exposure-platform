<x-layouts.app :title="__('Abonnement')">
    <h1 class="mb-6 text-2xl font-bold">{{ __('Abonnement') }}</h1>

    <section class="card max-w-2xl">
        <p class="text-sm text-muted">{{ __('Offre actuelle') }}</p>
        <p class="text-2xl font-bold">{{ __('plan_'.$plan) }}</p>
        @if ($billable->subscription_status)
            <p class="mt-1 text-sm text-muted">
                {{ __('Statut : :status', ['status' => __('subscription_'.$billable->subscription_status)]) }}
                @if ($billable->current_period_end) · {{ $billable->cancel_at_period_end ? __('se termine le :date', ['date' => $billable->current_period_end->isoFormat('LL')]) : __('renouvellement le :date', ['date' => $billable->current_period_end->isoFormat('LL')]) }} @endif
            </p>
        @elseif ($billable->trial_ends_at?->isFuture())
            <p class="mt-1 text-sm text-muted">{{ __('Essai gratuit jusqu’au :date, sans carte bancaire.', ['date' => $billable->trial_ends_at->isoFormat('LL')]) }}</p>
        @endif

        @if (! $enabled)
            <p class="mt-6 rounded-lg bg-amber-50 p-4 text-sm text-amber-900">{{ __('Paiement non configuré sur cette installation (clés Stripe absentes) : les offres par défaut s’appliquent.') }}</p>
        @else
            <div class="mt-6 flex flex-wrap gap-3">
                @if ($billable->stripe_subscription_id && $billable->subscription_status !== 'canceled')
                    <form method="POST" action="{{ route('billing.portal') }}">@csrf<button class="btn-primary">{{ __('Gérer : moyen de paiement, factures, résiliation') }}</button></form>
                @else
                    @foreach ($offers as $offer)
                        <form method="POST" action="{{ route('billing.checkout') }}">@csrf<input type="hidden" name="plan" value="{{ $offer }}"><button class="btn-primary">{{ __('S’abonner à l’offre :plan', ['plan' => __('plan_'.$offer)]) }}</button></form>
                    @endforeach
                @endif
            </div>
            <p class="mt-4 text-xs text-muted">{{ __('Paiement par carte, prélèvement SEPA, Apple Pay ou Google Pay, sur une page sécurisée de Stripe. Résiliation en quelques clics, sans appel ni email. Droit de rétractation de 14 jours pour les particuliers.') }}</p>
        @endif
    </section>
</x-layouts.app>
