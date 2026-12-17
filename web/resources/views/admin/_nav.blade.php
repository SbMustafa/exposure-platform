<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-bold">{{ __('Back-office') }} <span class="badge ml-2 bg-red-600 text-white">{{ auth()->user()->staff_role }}</span></h1>
</div>
<nav class="mb-8 flex flex-wrap gap-2 border-b border-line-strong pb-4 text-sm font-medium">
    @foreach (array_filter([['admin.dashboard', 'Vue d’ensemble'], ['admin.users', 'Comptes'], ['admin.organizations', 'Organisations'], auth()->user()->isSuperAdmin() ? ['admin.operations', 'Opérations'] : null, ['admin.audit', 'Journal du personnel']]) as [$route, $label])
        <a href="{{ route($route) }}" @class(['rounded-lg px-3 py-2', 'bg-brand-600 text-white' => request()->routeIs($route), 'text-muted hover:bg-surface-muted' => ! request()->routeIs($route)])>{{ __($label) }}</a>
    @endforeach
    @if (auth()->user()->isSuperAdmin())
        <a href="{{ url(config('horizon.path', 'horizon')) }}" class="rounded-lg px-3 py-2 text-muted hover:bg-surface-muted">{{ __('Files de tâches (Horizon)') }} ↗</a>
    @endif
</nav>
