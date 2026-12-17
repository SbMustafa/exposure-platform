<div {{ $attributes->class('flex gap-2 text-xs') }}>
    @foreach (['fr' => 'FR', 'en' => 'EN'] as $code => $label)
        <a href="{{ route('locale', $code) }}" @class(['font-semibold text-ink' => app()->getLocale() === $code, 'text-muted hover:text-ink' => app()->getLocale() !== $code]) hreflang="{{ $code }}">{{ $label }}</a>
    @endforeach
</div>
