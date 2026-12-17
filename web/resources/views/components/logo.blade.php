<a href="{{ auth()->check() ? route('dashboard') : route('home') }}" class="flex items-center gap-2 font-bold text-ink">
    <svg class="h-7 w-7 text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/></svg>
    <span class="text-gradient">{{ config('app.name') }}</span>
</a>
