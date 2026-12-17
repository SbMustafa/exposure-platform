<x-layouts.app :title="__('Organisations')">
    @include('admin._nav')
    <div class="card overflow-x-auto p-0">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-line-strong text-muted"><tr><th class="px-4 py-2">{{ __('Nom') }}</th><th class="px-4 py-2">{{ __('Offre') }}</th><th class="px-4 py-2">{{ __('Membres') }}</th><th class="px-4 py-2">{{ __('Éléments') }}</th><th class="px-4 py-2">{{ __('Création') }}</th></tr></thead>
            <tbody class="divide-y divide-line">
                @foreach ($organizations as $o)
                    <tr><td class="px-4 py-2">{{ $o->name }}</td><td class="px-4 py-2">{{ __('plan_'.app(\App\Services\Plans::class)->of($o)) }}@if ($o->trial_ends_at?->isFuture()) · {{ __('essai') }}@endif</td><td class="px-4 py-2">{{ $o->members_count }}</td><td class="px-4 py-2">{{ $o->assets_count }}</td><td class="px-4 py-2 text-muted">{{ $o->created_at->isoFormat('L') }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $organizations->links() }}</div>
</x-layouts.app>
