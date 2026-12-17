<x-layouts.app :title="__('Journal du personnel')">
    @include('admin._nav')
    <p class="mb-4 text-sm text-muted">{{ __('Toutes les actions du personnel. Ce journal ne peut être ni modifié ni effacé depuis l’application.') }}</p>
    <div class="card overflow-x-auto p-0">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-line-strong text-muted"><tr><th class="px-4 py-2">{{ __('Date') }}</th><th class="px-4 py-2">{{ __('Qui') }}</th><th class="px-4 py-2">{{ __('Action') }}</th><th class="px-4 py-2">{{ __('Cible') }}</th><th class="px-4 py-2">IP</th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($logs as $l)
                    <tr><td class="whitespace-nowrap px-4 py-2">{{ $l->created_at->isoFormat('L LT') }}</td><td class="px-4 py-2">{{ $l->staff?->email ?? __('ligne de commande') }}</td><td class="px-4 py-2 font-mono text-xs">{{ $l->action }}</td><td class="px-4 py-2">{{ $l->target }}</td><td class="px-4 py-2 font-mono text-xs">{{ $l->ip }}</td></tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-muted">{{ __('Aucun événement.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
</x-layouts.app>
