@props(['title' => null])
@php
    $ws = $workspace ?? app(\App\Support\Workspace::class);
    $orgs = auth()->user()->organizations()->orderBy('name')->get();
    $isActive = function (array $item) use ($navModule) {
        $params = $item[5] ?? [];
        if (isset($params['module'])) {
            return request()->routeIs('findings.index') && $navModule === $params['module'];
        }
        if ($item[0] === 'findings.index' && $navModule) {
            return false;
        }

        return $item[1] !== [] && request()->routeIs(...$item[1]);
    };
@endphp
<x-layouts.base :title="$title">
    <div class="min-h-full lg:flex">
        {{-- Sidebar (desktop) / collapsible menu (mobile): same content. --}}
        <details class="group border-b border-line-strong bg-surface lg:hidden">
            <summary class="flex cursor-pointer list-none items-center justify-between px-4 py-3">
                <x-logo />
                <span class="flex items-center gap-2 text-sm text-muted"><x-icon name="menu" /> {{ __('Menu') }}</span>
            </summary>
            <div class="border-t border-line p-3">@include('components.layouts._sidebar')</div>
        </details>

        <aside class="hidden w-72 shrink-0 border-r border-line-strong bg-surface lg:flex lg:min-h-screen lg:flex-col">
            <div class="px-5 py-5"><x-logo /></div>
            <div class="flex-1 px-3 pb-4">@include('components.layouts._sidebar')</div>
        </aside>

        <div class="min-w-0 flex-1">
            @if ($demoMode ?? false)
                <div class="bg-amber-50 px-4 py-2 text-center text-xs text-amber-800 ring-1 ring-amber-200">
                    {{ __('Mode démonstration : les fuites affichées sont simulées (aucune clé HIBP configurée).') }}
                </div>
            @endif

            {{-- Live scan status: polled while something is being analysed, the page refreshes itself when done. --}}
            <div data-live-scan data-scanning="{{ $liveScanning ? '1' : '0' }}" data-url="{{ route('scans.status') }}"
                 @class(['flex items-center justify-center gap-2 bg-brand-50 px-4 py-2 text-sm text-brand-900', 'hidden' => ! $liveScanning])>
                <x-spinner />
                <span data-live-scan-label>{{ __('Analyse en cours… la page se mettra à jour toute seule.') }}</span>
            </div>

            <main class="mx-auto max-w-6xl px-4 py-8 lg:px-8">
                <x-flash />
                @if (auth()->user()->supportGrants()->whereNull('approved_at')->whereNull('denied_at')->where('created_at', '>', now()->subDays(7))->exists())
                    <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">
                        <span>{{ __('Le support demande l’accès à votre compte. Rien n’est visible sans votre accord.') }}</span>
                        <a href="{{ route('support-access.index') }}" class="btn-secondary">{{ __('Répondre') }}</a>
                    </div>
                @endif
                @foreach (['invitation', 'account'] as $key)
                    @error($key)<div class="mb-6 rounded-lg bg-red-50 p-4 text-sm text-red-700 ring-1 ring-red-200" role="alert">{{ $message }}</div>@enderror
                @endforeach
                {{ $slot }}
                <x-leakcheck-attribution class="mt-12 text-center" />
            </main>
        </div>
    </div>
</x-layouts.base>
