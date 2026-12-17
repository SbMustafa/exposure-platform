<x-layouts.app :title="__('Comptes')">
    @include('admin._nav')
    <form method="GET" class="mb-4 flex gap-2"><input name="q" value="{{ $q }}" placeholder="{{ __('Email ou nom') }}" class="input w-72 py-2"><button class="btn-secondary">{{ __('Rechercher') }}</button></form>
    <div class="card overflow-x-auto p-0">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-line-strong text-muted"><tr><th class="px-4 py-2">{{ __('Compte') }}</th><th class="px-4 py-2">{{ __('Offre') }}</th><th class="px-4 py-2">{{ __('Éléments') }}</th><th class="px-4 py-2">{{ __('Organisations') }}</th><th class="px-4 py-2">{{ __('Statut') }}</th><th class="px-4 py-2">{{ __('Inscription') }}</th></tr></thead>
            <tbody class="divide-y divide-line">
                @foreach ($users as $u)
                    <tr>
                        <td class="px-4 py-2"><a href="{{ route('admin.user', $u) }}" class="btn-link">{{ $u->email }}</a> @if ($u->staff_role)<span class="badge bg-red-100 text-red-700">{{ $u->staff_role }}</span>@endif</td>
                        <td class="px-4 py-2">{{ __('plan_'.app(\App\Services\Plans::class)->of($u)) }}</td>
                        <td class="px-4 py-2">{{ $u->assets_count }}</td>
                        <td class="px-4 py-2">{{ $u->organizations_count }}</td>
                        <td class="px-4 py-2">{{ $u->suspended_at ? __('Suspendu') : ($u->deactivated_at ? __('Suppression en cours') : ($u->email_verified_at ? __('Actif') : __('Email non confirmé'))) }}</td>
                        <td class="px-4 py-2 text-muted">{{ $u->created_at->isoFormat('L') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>
</x-layouts.app>
