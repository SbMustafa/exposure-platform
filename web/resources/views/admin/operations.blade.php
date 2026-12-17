<x-layouts.app :title="__('Opérations')">
    @include('admin._nav')
    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h2 class="mb-1 font-semibold">{{ __('Modules') }}</h2>
            <p class="mb-4 text-sm text-muted">{{ __('Couper un module arrête immédiatement les nouvelles analyses de ce type (fournisseur en panne, abus, quota dépassé).') }}</p>
            <ul class="divide-y divide-line">
                @foreach ($modules as $module => $enabled)
                    <li class="flex items-center justify-between py-2 text-sm">
                        <span>{{ __('module_'.$module) }} · <span @class(['text-emerald-700' => $enabled, 'text-red-700' => ! $enabled])>{{ $enabled ? __('actif') : __('coupé') }}</span></span>
                        <form method="POST" action="{{ route('admin.modules') }}" @if ($enabled) data-confirm="{{ __('Couper ce module ?') }}" @endif>
                            @csrf <input type="hidden" name="module" value="{{ $module }}"><input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
                            <button @class(['btn-danger' => $enabled, 'btn-secondary' => ! $enabled])>{{ $enabled ? __('Couper') : __('Réactiver') }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <dl class="mt-4 space-y-1 text-sm text-muted">
                <div>{{ __('Analyses en file : :q, en cours : :r', ['q' => $queue['queued'], 'r' => $queue['running']]) }}</div>
                @foreach ($providers as $name => $mode)<div>{{ $name }} : {{ $mode }}</div>@endforeach
            </dl>
        </section>

        <section class="card">
            <h2 class="mb-1 font-semibold">{{ __('Domaines à ne jamais analyser') }}</h2>
            <p class="mb-4 text-sm text-muted">{{ __('Pour les propriétaires qui s’opposent aux analyses. Bloque aussi leurs sous-domaines, l’analyse gratuite et l’ajout comme élément surveillé.') }}</p>
            <form method="POST" action="{{ route('admin.domains.block') }}" class="mb-4 space-y-2">
                @csrf
                <input name="domain" class="input" placeholder="exemple.fr" required>
                <input name="reason" class="input" placeholder="{{ __('Motif') }}" required minlength="5">
                @error('domain')<p class="error">{{ $message }}</p>@enderror
                <button class="btn-primary w-full">{{ __('Bloquer') }}</button>
            </form>
            <ul class="divide-y divide-line text-sm">
                @forelse ($blocked as $b)
                    <li class="flex items-center justify-between py-2"><span><span class="font-mono">{{ $b->domain }}</span> <span class="text-muted">· {{ $b->reason }}</span></span>
                        <form method="POST" action="{{ route('admin.domains.unblock') }}">@csrf @method('DELETE')<input type="hidden" name="domain" value="{{ $b->domain }}"><button class="btn-link text-red-600">{{ __('Retirer') }}</button></form></li>
                @empty
                    <li class="py-2 text-muted">{{ __('Aucun.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.app>
