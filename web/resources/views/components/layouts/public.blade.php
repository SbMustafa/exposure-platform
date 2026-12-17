@props(['title' => null, 'refresh' => null])
<x-layouts.base :title="$title" :refresh="$refresh">
    <header class="border-b border-line-strong bg-surface">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4">
            <x-logo />
            <nav class="flex items-center gap-4 text-sm">
                <x-theme-switch />
                <x-locale-switch />
                <a href="{{ route('tools.password') }}" class="text-muted hover:text-ink">{{ __('Tester un mot de passe') }}</a>
                @auth
                    <a href="{{ route('dashboard') }}" class="btn-primary">{{ __('Mon espace') }}</a>
                @else
                    <a href="{{ route('login') }}" class="text-muted hover:text-ink">{{ __('Connexion') }}</a>
                    <a href="{{ route('register') }}" class="btn-primary">{{ __('Créer un compte') }}</a>
                @endauth
            </nav>
        </div>
    </header>
    <main>{{ $slot }}</main>
    <footer class="mt-24 border-t border-line-strong py-8 text-center text-sm text-muted">
        {{ __('Nous n’analysons que les éléments dont vous prouvez être propriétaire.') }}
        <x-leakcheck-attribution class="mt-2" />
    </footer>
</x-layouts.base>
