@props(['title' => null])
<x-layouts.base :title="$title">
    <div class="flex min-h-full flex-col items-center justify-center px-4 py-12">
        <div class="mb-8"><x-logo /></div>
        <div class="card w-full max-w-md">
            <x-flash />
            {{ $slot }}
        </div>
        <div class="mt-6 flex items-center justify-center gap-3"><x-theme-switch /><x-locale-switch /></div>
        <x-leakcheck-attribution class="mt-4 text-center" />
    </div>
</x-layouts.base>
