<x-layouts.guest :title="__('Supprimer mon compte')">
    <h1 class="mb-2 text-xl font-bold text-red-700">{{ __('Supprimer définitivement mon compte') }}</h1>
    <p class="mb-6 text-sm text-muted">{{ __('Le compte sera désactivé immédiatement et la surveillance arrêtée. Toutes vos données seront effacées sous 30 jours. Cette action est irréversible.') }}</p>
    <form method="POST" action="{{ URL::temporarySignedRoute('account.delete', now()->addMinutes(15), ['user' => auth()->id()]) }}">
        @csrf @method('DELETE')
        <button class="btn-danger w-full">{{ __('Oui, supprimer mon compte') }}</button>
    </form>
    <a href="{{ route('dashboard') }}" class="btn-secondary mt-3 w-full">{{ __('Annuler') }}</a>
</x-layouts.guest>
