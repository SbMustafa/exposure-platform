<x-layouts.app :title="$removal->target_name">
    @php($eventLabel = fn ($t) => match ($t) {
        'created' => __('Demande créée'),
        'sent' => __('Demande envoyée'),
        'acknowledged' => __('Accusé de réception reçu'),
        'completed' => __('Suppression confirmée'),
        'refused' => __('Demande refusée'),
        'reminder' => __('Relance envoyée'),
        'deadline_missed' => __('Délai légal dépassé'),
        default => $t,
    })

    <a href="{{ route('removal.index') }}" class="mb-4 inline-block text-sm text-muted hover:text-ink">&larr; {{ __('Retour au suivi') }}</a>

    @if (session('status'))
        <div class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">{{ session('status') }}</div>
    @endif

    <div class="mb-4 flex items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ $removal->target_name }}</h1>
            <p class="text-sm text-muted">{{ $removal->type->label() }} · {{ $removal->type->legalLabel() }} · {{ $removal->method->label() }}</p>
        </div>
        <span class="shrink-0 rounded-full bg-surface-muted px-3 py-1 text-sm font-medium">{{ $removal->status->label() }}</span>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @if ($removal->type->value === 'delisting')
                @php($googleKind = optional($removal->events->firstWhere('type', 'created'))->note)
                @php($googleUrl = $googleForms[$googleKind] ?? $googleForms['rtbf'])
                <div class="card">
                    <h2 class="mb-3 font-semibold">{{ __('Déréférencement Google') }}</h2>
                    @if ($removal->target_url)
                        <p class="mb-3 break-all text-sm text-muted">{{ __('Page visée :') }} {{ $removal->target_url }}</p>
                    @endif
                    <p class="mb-4 text-sm text-muted">{{ __('Ouvrez le formulaire Google, collez l’URL ci-dessus et la justification de la lettre, puis indiquez ci-dessous ce qu’il s’est passé.') }}</p>
                    <a href="{{ $googleUrl }}" target="_blank" rel="noopener nofollow" class="btn-primary inline-block">{{ __('Ouvrir le formulaire Google') }}</a>
                </div>
            @endif

            <div class="card">
                <h2 class="mb-3 font-semibold">{{ __('La lettre') }}</h2>
                <p class="mb-4 text-sm text-muted">{{ __('Relisez la lettre générée, puis envoyez-la au courtier (e-mail ou formulaire), et indiquez ci-dessous ce qu’il s’est passé.') }}</p>
                <a href="{{ route('removal.letter', $removal) }}" target="_blank" rel="noopener" class="btn-secondary inline-block">{{ __('Ouvrir la lettre (PDF)') }}</a>
                @if ($removal->broker?->dpo_email)
                    <p class="mt-3 text-sm text-muted">{{ __('Destinataire : :email', ['email' => $removal->broker->dpo_email]) }}</p>
                @elseif ($removal->broker?->removal_url)
                    <p class="mt-3 text-sm text-muted">{{ __('Formulaire : :url', ['url' => $removal->broker->removal_url]) }}</p>
                @endif
            </div>

            @if ($removal->status->isOpen())
                <div class="card">
                    <h2 class="mb-3 font-semibold">{{ __('Mettre à jour le suivi') }}</h2>
                    <div class="flex flex-wrap gap-2">
                        @if ($removal->status === \App\Enums\RemovalStatus::Draft)
                            <x-removal-action :removal="$removal" action="sent" :label="__('Marquer comme envoyée')" />
                        @else
                            <x-removal-action :removal="$removal" action="acknowledged" :label="__('Accusé de réception')" />
                            <x-removal-action :removal="$removal" action="completed" :label="__('Suppression confirmée')" />
                            <x-removal-action :removal="$removal" action="remind" :label="__('Relancer')" />
                        @endif
                    </div>
                    @unless ($removal->status === \App\Enums\RemovalStatus::Draft)
                        <form method="POST" action="{{ route('removal.transition', $removal) }}" class="mt-3 flex gap-2">
                            @csrf
                            <input type="hidden" name="action" value="refused">
                            <input type="text" name="reason" class="input" placeholder="{{ __('Motif du refus (facultatif)') }}" maxlength="500">
                            <button class="btn-danger shrink-0">{{ __('Refus') }}</button>
                        </form>
                    @endunless
                </div>
            @endif

            @if ($canComplain)
                <div class="card border-orange-200">
                    <h2 class="mb-1 font-semibold">{{ __('Saisir la CNIL') }}</h2>
                    <p class="mb-4 text-sm text-muted">{{ __('Le délai légal est dépassé ou la demande a été refusée. Nous avons pré-rempli une plainte que vous pouvez relire et déposer.') }}</p>
                    <a href="{{ route('removal.complaint', $removal) }}" target="_blank" rel="noopener" class="btn-secondary inline-block">{{ __('Ouvrir la plainte CNIL (PDF)') }}</a>
                </div>
            @endif

            <div class="card">
                <h2 class="mb-3 font-semibold">{{ __('Historique') }}</h2>
                <ol class="space-y-2 text-sm">
                    @foreach ($removal->events as $event)
                        <li class="flex gap-3">
                            <span class="shrink-0 text-muted tabular">{{ $event->created_at->isoFormat('L') }}</span>
                            <span>{{ $eventLabel($event->type) }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

        <div class="card h-fit space-y-2 text-sm">
            <h2 class="mb-1 font-semibold">{{ __('Détails') }}</h2>
            @if ($removal->sent_at)<div class="flex justify-between gap-2"><span class="text-muted">{{ __('Envoyée') }}</span><span>{{ $removal->sent_at->isoFormat('LL') }}</span></div>@endif
            @if ($removal->deadline_at)<div class="flex justify-between gap-2"><span class="text-muted">{{ __('Échéance légale') }}</span><span>{{ $removal->deadline_at->isoFormat('LL') }}</span></div>@endif
            @if ($removal->next_action_at)<div class="flex justify-between gap-2"><span class="text-muted">{{ __('Prochaine action') }}</span><span>{{ $removal->next_action_at->isoFormat('LL') }}</span></div>@endif
            <div class="flex justify-between gap-2"><span class="text-muted">{{ __('Confirmée par re-scan') }}</span><span>{{ $removal->confirmed_by_rescan ? __('Oui') : __('Non') }}</span></div>
        </div>
    </div>
</x-layouts.app>
