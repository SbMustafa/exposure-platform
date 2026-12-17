<x-layouts.guest title="{{ __('Nouveau mot de passe') }}">
    <h1 class="mb-6 text-xl font-bold">{{ __('Choisir un nouveau mot de passe') }}</h1>
    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-field name="email" :label="__('Email')" type="email" :value="$request->email" autocomplete="email" required />
        <x-field name="password" :label="__('Nouveau mot de passe')" type="password" autocomplete="new-password" minlength="12" required
                 :hint="__('12 caractères minimum. Les mots de passe présents dans des fuites sont refusés.')" />
        <x-field name="password_confirmation" :label="__('Confirmation')" type="password" autocomplete="new-password" required />
        <button class="btn-primary w-full">{{ __('Enregistrer') }}</button>
    </form>
</x-layouts.guest>
