<x-layouts.app :title="__('Journal d’audit')">
    <h1 class="mb-4 text-2xl font-bold">{{ $workspace->organization->name }}</h1>
    @include('org._nav')

    <form method="GET" class="mb-4 flex flex-wrap gap-2 text-sm">
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Action ou cible') }}" class="input w-56 py-2">
        <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="input w-auto py-2" aria-label="{{ __('Du') }}">
        <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="input w-auto py-2" aria-label="{{ __('Au') }}">
        <button class="btn-secondary">{{ __('Filtrer') }}</button>
        <a href="{{ route('org.audit', [...$filters, 'format' => 'csv']) }}" class="btn-secondary">{{ __('Exporter (CSV)') }}</a>
    </form>

    <div class="card overflow-x-auto p-0">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-line-strong text-muted"><tr>
                <th class="px-4 py-2">{{ __('Date') }}</th><th class="px-4 py-2">{{ __('Qui') }}</th><th class="px-4 py-2">{{ __('Action') }}</th><th class="px-4 py-2">{{ __('Cible') }}</th><th class="px-4 py-2">IP</th>
            </tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($logs as $log)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-2">{{ $log->created_at->setTimezone(auth()->user()->timezone ?: 'Europe/Paris')->isoFormat('L LT') }}</td>
                        <td class="px-4 py-2">{{ $log->user?->email ?? __('système') }}</td>
                        <td class="px-4 py-2 font-mono text-xs">{{ $log->action }}</td>
                        <td class="px-4 py-2">{{ $log->target }}</td>
                        <td class="px-4 py-2 font-mono text-xs">{{ $log->ip }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-muted">{{ __('Aucun événement.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
    <p class="mt-2 text-xs text-muted">{{ __('Chaque action est enregistrée et conservée un an.') }}</p>
</x-layouts.app>
