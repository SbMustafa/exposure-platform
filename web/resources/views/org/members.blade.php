<x-layouts.app :title="__('Membres')">
    <h1 class="mb-4 text-2xl font-bold">{{ $organization->name }}</h1>
    @include('org._nav')

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <h2 class="mb-4 text-lg font-semibold">{{ __('Membres') }}</h2>
            <ul class="divide-y divide-line">
                @foreach ($members as $member)
                    @php($role = \App\Enums\OrgRole::from($member->pivot->role))
                    <li class="flex flex-wrap items-center gap-3 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ $member->name }} @if ($member->is($me))<span class="text-xs text-muted">({{ __('vous') }})</span>@endif</p>
                            <p class="text-sm text-muted">{{ $member->email }}</p>
                        </div>
                        @if ($role === \App\Enums\OrgRole::Owner || $member->is($me))
                            <span class="badge bg-surface-muted text-ink">{{ $role->label() }}</span>
                        @else
                            <form method="POST" action="{{ route('org.members.role', $member) }}" class="flex gap-2">
                                @csrf @method('PUT')
                                <select name="role" class="input w-auto py-1.5 text-sm">
                                    @foreach (\App\Enums\OrgRole::assignable() as $r)
                                        <option value="{{ $r->value }}" @selected($r === $role)>{{ $r->label() }}</option>
                                    @endforeach
                                </select>
                                <button class="btn-secondary py-1.5">{{ __('Enregistrer') }}</button>
                            </form>
                            <form method="POST" action="{{ route('org.members.remove', $member) }}" data-confirm="{{ __('Retirer ce membre de l’organisation ?') }}">
                                @csrf @method('DELETE')
                                <button class="btn-link text-red-600">{{ __('Retirer') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($invitations->isNotEmpty())
                <h3 class="mt-6 mb-2 font-semibold">{{ __('Invitations en attente') }}</h3>
                <ul class="divide-y divide-line text-sm">
                    @foreach ($invitations as $inv)
                        <li class="flex items-center justify-between py-2">
                            <span>{{ $inv->email }} · {{ $inv->role->label() }} · {{ __('expire :when', ['when' => $inv->expires_at->diffForHumans()]) }}</span>
                            <form method="POST" action="{{ route('org.invitations.revoke', $inv) }}">@csrf @method('DELETE')<button class="btn-link text-red-600">{{ __('Annuler') }}</button></form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div class="space-y-6">
            <section class="card">
                <h2 class="mb-4 font-semibold">{{ __('Inviter un membre') }}</h2>
                <form method="POST" action="{{ route('org.invite') }}" class="space-y-4">
                    @csrf
                    <x-field name="email" :label="__('Email')" type="email" required />
                    <div>
                        <label for="role" class="label">{{ __('Rôle') }}</label>
                        <select id="role" name="role" class="input">
                            @foreach (\App\Enums\OrgRole::assignable() as $r)
                                <option value="{{ $r->value }}" @selected($r === \App\Enums\OrgRole::Analyst)>{{ $r->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="btn-primary w-full">{{ __('Envoyer l’invitation') }}</button>
                </form>
                <dl class="mt-4 space-y-1 text-xs text-muted">
                    <div><dt class="inline font-semibold">{{ __('Administrateur') }} :</dt> <dd class="inline">{{ __('membres, éléments, paramètres') }}</dd></div>
                    <div><dt class="inline font-semibold">{{ __('Analyste') }} :</dt> <dd class="inline">{{ __('voit et traite les résultats, lance des analyses') }}</dd></div>
                    <div><dt class="inline font-semibold">{{ __('Lecteur') }} :</dt> <dd class="inline">{{ __('tableau de bord simplifié et synthèse uniquement') }}</dd></div>
                </dl>
            </section>

            @if ($isOwner && $members->count() > 1)
                <section class="card">
                    <h2 class="mb-2 font-semibold">{{ __('Transférer la propriété') }}</h2>
                    <p class="mb-4 text-sm text-muted">{{ __('Le nouveau propriétaire gère la facturation et peut supprimer l’organisation. Vous devenez administrateur.') }}</p>
                    <form method="POST" action="{{ route('org.transfer') }}" class="space-y-3" data-confirm="{{ __('Transférer la propriété ? Cette action ne peut être annulée que par le nouveau propriétaire.') }}">
                        @csrf
                        <select name="user_id" class="input">
                            @foreach ($members->reject(fn ($m) => $m->is($me)) as $m)
                                <option value="{{ $m->id }}">{{ $m->name }} ({{ $m->email }})</option>
                            @endforeach
                        </select>
                        <input type="password" name="password" class="input" placeholder="{{ __('Votre mot de passe') }}" autocomplete="current-password" required>
                        @error('password')<p class="error">{{ $message }}</p>@enderror
                        <button class="btn-secondary w-full">{{ __('Transférer') }}</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-layouts.app>
