<nav class="mb-8 flex flex-wrap gap-2 border-b border-line-strong pb-4 text-sm font-medium">
    @foreach ([['org.members', 'Membres'], ['org.settings', 'Paramètres'], ['org.audit', 'Journal d’audit']] as [$route, $label])
        <a href="{{ route($route) }}" @class(['rounded-lg px-3 py-2', 'bg-brand-600 text-white' => request()->routeIs($route), 'text-muted hover:bg-surface-muted' => ! request()->routeIs($route)])>{{ __($label) }}</a>
    @endforeach
</nav>
