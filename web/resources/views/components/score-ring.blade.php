@props(['score' => null, 'grade' => null, 'size' => 160])
@php
    $r = 52;
    $c = 2 * M_PI * $r;
    $value = $score ?? 0;
@endphp
<div class="relative inline-flex items-center justify-center" aria-label="Score {{ $score ?? 'en attente' }} sur 100">
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 120 120" class="-rotate-90">
        <circle cx="60" cy="60" r="{{ $r }}" fill="none" stroke="currentColor" stroke-width="10" class="text-line"/>
        @if ($score !== null)
            <circle cx="60" cy="60" r="{{ $r }}" fill="none" stroke="currentColor" stroke-width="10" stroke-linecap="round"
                    stroke-dasharray="{{ round($c * $value / 100, 2) }} {{ round($c, 2) }}" class="grade-{{ $grade }}"/>
        @endif
    </svg>
    <div class="absolute text-center">
        @if ($score !== null)
            <div class="text-4xl font-bold tabular grade-{{ $grade }}">{{ $grade }}</div>
            <div class="text-sm text-muted tabular">{{ $score }}/100</div>
        @else
            <div class="text-sm text-muted">{{ __('En attente') }}</div>
        @endif
    </div>
</div>
