{{-- Workspace switcher --}}
<details class="relative mb-5">
    <summary class="flex cursor-pointer list-none items-center gap-3 rounded-lg border border-line-strong px-3 py-2 hover:bg-surface-muted">
        <span class="flex h-8 w-8 items-center justify-center rounded-md {{ $ws->isOrganization() ? 'bg-brand-600 text-white' : 'bg-brand-100 text-brand-700' }}">
            <x-icon :name="$ws->isOrganization() ? 'building' : 'shield'" class="h-4 w-4" />
        </span>
        <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-semibold">{{ $ws->organization?->name ?? __('Espace personnel') }}</span>
            <span class="block text-xs text-muted">{{ $ws->role?->label() ?? auth()->user()->name }}</span>
        </span>
        <span aria-hidden="true" class="text-faint">▾</span>
    </summary>
    <div class="absolute inset-x-0 z-30 mt-1 rounded-lg border border-line-strong bg-surface p-1 shadow-lg">
        <form method="POST" action="{{ route('workspace.switch') }}">
            @csrf
            <button class="w-full rounded px-3 py-2 text-left text-sm hover:bg-surface-muted {{ $ws->isOrganization() ? '' : 'font-semibold' }}">{{ __('Espace personnel') }}</button>
        </form>
        @foreach ($orgs as $org)
            <form method="POST" action="{{ route('workspace.switch') }}">
                @csrf <input type="hidden" name="organization" value="{{ $org->id }}">
                <button class="w-full rounded px-3 py-2 text-left text-sm hover:bg-surface-muted {{ $ws->organization?->id === $org->id ? 'font-semibold' : '' }}">{{ $org->name }}</button>
            </form>
        @endforeach
        <a href="{{ route('org.create') }}" class="block rounded px-3 py-2 text-sm text-brand-700 hover:bg-surface-muted">+ {{ __('Créer une organisation') }}</a>
    </div>
</details>

<nav class="space-y-5 text-sm" aria-label="{{ __('Navigation principale') }}">
    @foreach ($navSections as $section => $items)
        <div>
            @if ($section)<p class="mb-1 px-3 text-xs font-semibold uppercase tracking-wide text-faint">{{ __($section) }}</p>@endif
            <ul class="space-y-0.5">
                @foreach ($items as $item)
                    @php($active = $isActive($item))
                    <li>
                        <a href="{{ route($item[0], $item[5] ?? []) }}" @class(['flex items-center gap-3 rounded-lg px-3 py-2 font-medium', 'bg-brand-50 text-brand-700' => $active, 'text-ink hover:bg-surface-muted' => ! $active]) @if ($active) aria-current="page" @endif>
                            <x-icon :name="$item[3]" class="h-5 w-5 shrink-0 {{ $active ? 'text-brand-600' : 'text-faint' }}" />
                            <span class="flex-1">{{ __($item[2]) }}</span>
                            @if ($item[4])
                                <span class="rounded-full bg-surface-muted px-2 py-0.5 text-xs font-semibold text-ink">{{ $item[4] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach

    <div class="border-t border-line pt-4">
        <ul class="space-y-0.5">
            @if (auth()->user()->staff_role)
                <li><a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 font-medium text-red-700 hover:bg-red-50"><x-icon name="lock" class="h-5 w-5" /> {{ __('Back-office') }}</a></li>
            @endif
            @php($settingsActive = request()->routeIs('settings.*', 'support-access.*') || (! $ws->isOrganization() && request()->routeIs('billing.*')))
            <li><a href="{{ route('settings.preferences') }}" @class(['flex items-center gap-3 rounded-lg px-3 py-2 font-medium', 'bg-brand-50 text-brand-700' => $settingsActive, 'text-ink hover:bg-surface-muted' => ! $settingsActive])><x-icon name="cog" class="h-5 w-5 text-faint" /> {{ $ws->isOrganization() ? __('Mon compte') : __('Paramètres') }}</a></li>
            <li>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="flex w-full items-center gap-3 rounded-lg px-3 py-2 font-medium text-muted hover:bg-surface-muted"><x-icon name="logout" class="h-5 w-5" /> {{ __('Déconnexion') }}</button>
                </form>
            </li>
        </ul>
        <div class="mt-3 flex items-center justify-between gap-2 px-3">
            <p class="min-w-0 truncate text-xs text-faint">{{ auth()->user()->email }}</p>
            <x-theme-switch />
        </div>
    </div>
</nav>
