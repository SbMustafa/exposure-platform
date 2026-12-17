@props(['title' => null, 'refresh' => null])
@php
    $theme = auth()->user()?->theme ?? request()->cookie('theme') ?? 'system';
    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="h-full bg-bg {{ $theme === 'dark' ? 'dark' : '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    @if ($refresh)<meta http-equiv="refresh" content="{{ (int) $refresh }}">@endif
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    {{-- No-flash theme: decide dark before first paint. Nonce'd inline script is allowed by the CSP. --}}
    <script nonce="{{ $nonce }}">
        (function () {
            try {
                var t = localStorage.getItem('theme') || (document.cookie.match(/(?:^|; )theme=([^;]+)/) || [])[1] || 'system';
                var dark = t === 'dark' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
            } catch (e) {}
        })();
    </script>
    @php
        $i18n = ['passkeyLoginError' => __('Connexion par passkey impossible. Réessayez ou utilisez votre mot de passe.'), 'passkeyRegisterError' => __('La passkey n\'a pas pu être enregistrée.'), 'passkeyDefaultName' => __('Ma passkey'), 'checking' => __('Vérification…'), 'pwnedFound' => __('Ce mot de passe apparaît :count fois dans des fuites. Les attaquants le connaissent : ne l\'utilisez plus nulle part.'), 'pwnedClean' => __('Ce mot de passe n\'apparaît dans aucune fuite connue. Assurez-vous qu\'il soit unique pour chaque site.'), 'pwnedError' => __('Le service de vérification ne répond pas. Réessayez dans un instant.'), 'scanDone' => __('Analyse terminée, mise à jour…')];
    @endphp
    {{-- Data only (not executed), escaped so it cannot close the tag. --}}
    <script type="application/json" id="i18n">{!! json_encode($i18n, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full font-sans text-ink antialiased">
    {{ $slot }}
</body>
</html>
