<x-layouts.app :title="__('Back-office')">
    @include('admin._nav')
    <div class="grid grid-cols-2 gap-4 md:grid-cols-3">
        @foreach ($metrics as $label => $value)
            <div class="card"><p class="text-sm text-muted">{{ __($label) }}</p><p class="mt-1 text-3xl font-bold">{{ number_format($value, 0, ',', ' ') }}</p></div>
        @endforeach
    </div>
    <section class="card mt-6">
        <h2 class="mb-3 font-semibold">{{ __('Dernières analyses en échec') }}</h2>
        <ul class="divide-y divide-line text-sm">
            @forelse ($failedScans as $s)
                <li class="flex justify-between py-2"><span class="font-mono text-xs">{{ $s->id }} · {{ $s->asset?->type?->value }} · {{ $s->trigger }}</span><span class="text-red-700">{{ $s->error }}</span><span class="text-muted">{{ $s->created_at->diffForHumans() }}</span></li>
            @empty
                <li class="py-2 text-muted">{{ __('Aucune.') }}</li>
            @endforelse
        </ul>
    </section>
</x-layouts.app>
