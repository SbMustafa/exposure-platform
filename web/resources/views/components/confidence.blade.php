@props(['level'])
@php
    $map = [
        'high' => ['Vous, très probablement', 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200'],
        'medium' => ['Correspondance partielle', 'bg-amber-50 text-amber-800 ring-1 ring-amber-200'],
        'low' => ['Probablement pas vous', 'bg-red-50 text-red-700 ring-1 ring-red-200'],
        'unknown' => ['À confirmer', 'bg-surface-muted text-muted'],
    ];
    [$label, $classes] = $map[$level] ?? $map['unknown'];
@endphp
<span {{ $attributes->class(['badge', $classes]) }}>{{ __($label) }}</span>
