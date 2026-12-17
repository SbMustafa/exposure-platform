<div data-theme-switch data-theme-url="{{ auth()->check() ? route('settings.theme') : '' }}"
     {{ $attributes->class('inline-flex items-center gap-1 rounded-lg border border-line-strong bg-surface p-0.5') }}>
    @foreach (['light' => 'sun', 'system' => 'laptop', 'dark' => 'moon'] as $value => $icon)
        <button type="button" data-set-theme="{{ $value }}" aria-pressed="false"
                class="flex h-7 w-7 items-center justify-center rounded-md text-muted transition hover:bg-surface-muted aria-pressed:bg-brand-600 aria-pressed:text-white"
                title="{{ __(['light' => 'Clair', 'system' => 'Système', 'dark' => 'Sombre'][$value]) }}" aria-label="{{ __(['light' => 'Clair', 'system' => 'Système', 'dark' => 'Sombre'][$value]) }}">
            <x-icon :name="$icon" class="h-4 w-4" />
        </button>
    @endforeach
</div>
