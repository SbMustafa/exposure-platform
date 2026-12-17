<x-layouts.app :title="$asset->display_value">
    <nav class="mb-4 flex items-center gap-1 text-sm text-muted" aria-label="{{ __('Fil d’Ariane') }}">
        <a href="{{ route('assets.index') }}" class="hover:text-brand-700">{{ __('Éléments surveillés') }}</a>
        <x-icon name="chevron" class="h-3 w-3" />
        <span class="text-ink">{{ $asset->display_value }}</span>
    </nav>

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-brand-50 text-brand-600"><x-icon name="mail" class="h-6 w-6" /></span>
            <div>
                <h1 class="text-2xl font-bold">{{ $asset->display_value }}</h1>
                <p class="text-sm text-muted">
                    {{ $asset->status->label() }}
                    · @if ($scanning)<span class="inline-flex items-center gap-1 text-brand-700"><x-spinner class="h-3 w-3" /> {{ __('analyse en cours') }}</span>
                    @else {{ $asset->last_scanned_at ? __('analysé :when', ['when' => $asset->last_scanned_at->diffForHumans()]) : __('jamais analysé') }} @endif
                </p>
            </div>
        </div>
        <div class="flex gap-2">
            @if ($canRevealPasswords ?? false)
                <a href="{{ route('assets.passwords', $asset) }}" class="btn-secondary"><x-icon name="key" class="h-4 w-4" /> {{ __('Mots de passe retrouvés') }}</a>
            @endif
            @if ($canScan && $asset->isVerified())
                <form method="POST" action="{{ route('assets.scan', $asset) }}">@csrf<button class="btn-primary" @disabled($scanning)><x-icon name="refresh" class="h-4 w-4" /> {{ __('Analyser') }}</button></form>
            @endif
        </div>
    </div>

    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-4">
        <div class="card p-4"><p class="text-2xl font-bold">{{ $openCount }}</p><p class="text-sm text-muted">{{ __('Problèmes ouverts') }}</p></div>
        <div class="card p-4"><p @class(['text-2xl font-bold', 'text-red-600' => $passwordCount > 0])>{{ $passwordCount }}</p><p class="text-sm text-muted">{{ __('Mots de passe exposés') }}</p></div>
        <div class="card p-4"><p class="text-2xl font-bold">{{ $breachCount }}</p><p class="text-sm text-muted">{{ __('Fuites de données') }}</p></div>
        <div class="card p-4"><p @class(['text-2xl font-bold', 'text-red-600' => $stealerCount > 0])>{{ $stealerCount }}</p><p class="text-sm text-muted">{{ __('Logiciels espions') }}</p></div>
    </div>

    @if ($dataTypes->isNotEmpty())
        <section class="card mb-6">
            <h2 class="mb-3 font-semibold">{{ __('Ce qui circule à votre sujet') }}</h2>
            <ul class="flex flex-wrap gap-2">
                @foreach (\App\Services\Findings\DataTypes::labels($dataTypes->all()) as $label)
                    <li class="badge bg-surface-muted text-ink">{{ $label }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    @forelse ($groups as $key => [$label, $icon, $items])
        <section class="card mb-6 p-0">
            <h2 class="flex items-center gap-2 border-b border-line px-6 py-3 font-semibold"><x-icon :name="$icon" class="h-5 w-5 text-faint" /> {{ __($label) }} <span class="text-sm font-normal text-muted">({{ $items->count() }})</span></h2>
            <ul class="divide-y divide-line">
                @foreach ($items as $f)
                    <li>
                        <a href="{{ route('findings.show', $f) }}" class="flex flex-wrap items-center gap-4 px-6 py-3 hover:bg-surface-muted">
                            <x-severity :severity="$f->severity" class="shrink-0" />
                            <div class="min-w-0 flex-1">
                                <p @class(['font-medium', 'text-ink' => $f->status->isOpen(), 'text-faint line-through' => ! $f->status->isOpen()])>{{ $f->localizedTitle() }}</p>
                                <p class="text-xs text-muted">
                                    @if ($f->occurred_on){{ $f->occurred_on->isoFormat('MMMM YYYY') }} · @endif
                                    {{ \Illuminate\Support\Str::limit(mb_strtolower(implode(', ', \App\Services\Findings\DataTypes::labels($f->data_types ?? []))), 90) }}
                                </p>
                            </div>
                            <span class="text-sm text-muted">{{ $f->status->label() }}</span>
                            <x-icon name="chevron" class="h-4 w-4 text-faint" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <section class="card text-center">
            <span class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"><x-icon name="check" /></span>
            <p class="text-ink">{{ $scanning ? __('Analyse en cours…') : ($asset->last_scanned_at ? __('Aucune fuite connue pour cette adresse. Nous continuons de surveiller.') : __('Cette adresse n’a pas encore été analysée.')) }}</p>
        </section>
    @endforelse
</x-layouts.app>
