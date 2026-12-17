{{-- Required by the LeakCheck Public API terms (commercial use): a "Powered by LeakCheck" link wherever its data is used. --}}
@if (config('providers.breach.driver') === 'leakcheck')
    <p {{ $attributes->merge(['class' => 'text-xs text-faint']) }}>
        <a href="https://leakcheck.io" target="_blank" rel="noopener noreferrer" class="underline hover:text-ink">Powered by LeakCheck</a>
    </p>
@endif
