<x-layouts.guest title="{{ __('Créer un compte') }}">
    <h1 class="mb-2 text-xl font-bold">{{ __('Créer un compte') }}</h1>
    <p class="mb-6 text-sm text-muted">{{ __('Gratuit, sans carte bancaire.') }}</p>
    @if ($claim)
        <div class="mb-6 rounded-lg bg-brand-50 p-3 text-sm text-brand-900">{{ __('Votre adresse est déjà vérifiée grâce au lien reçu par email.') }}</div>
    @endif
    <form method="POST" action="{{ route('register') }}" class="space-y-4">
        @csrf
        <x-field name="name" :label="__('Nom')" autocomplete="name" required autofocus />
        <x-field name="email" :label="__('Email')" type="email" autocomplete="email" :value="$claim['email'] ?? null" required />
        <x-field name="password" :label="__('Mot de passe')" type="password" autocomplete="new-password" minlength="12" required
                 :hint="__('12 caractères minimum. Une phrase de plusieurs mots est idéale. Les mots de passe présents dans des fuites sont refusés.')" />
        <x-field name="password_confirmation" :label="__('Confirmation du mot de passe')" type="password" autocomplete="new-password" required />
        <label class="flex items-start gap-2 text-sm text-muted">
            <input type="checkbox" name="terms" value="1" class="mt-0.5 rounded border-line-strong" @checked(old('terms')) required>
            <span>{{ __('J’accepte les conditions d’utilisation et la politique de confidentialité.') }}</span>
        </label>
        @error('terms')<p class="error">{{ $message }}</p>@enderror
        <label class="flex items-start gap-2 text-sm text-muted">
            <input type="checkbox" name="marketing" value="1" class="mt-0.5 rounded border-line-strong" @checked(old('marketing'))>
            <span>{{ __('Je souhaite recevoir des conseils et nouveautés par email (facultatif).') }}</span>
        </label>
        <button class="btn-primary w-full">{{ __('Créer mon compte') }}</button>
    </form>
    <p class="mt-6 text-center text-sm text-muted">{{ __('Déjà inscrit ?') }} <a href="{{ route('login') }}" class="btn-link">{{ __('Connexion') }}</a></p>
</x-layouts.guest>
