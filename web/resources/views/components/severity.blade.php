@props(['severity'])
<span {{ $attributes->class(['badge', 'sev-'.$severity->value]) }}>{{ $severity->label() }}</span>
