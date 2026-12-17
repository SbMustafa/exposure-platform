{{-- White-label header: the client's accent colour and (optionally) logo on a client-facing report.
     $brandColor is a validated #RRGGBB value; $brandLogo is a local base64 data URI or null. --}}
<style>
    h1 { color: {{ $brandColor }}; }
    .brandbar { height: 4pt; background: {{ $brandColor }}; margin: 0 0 12pt; }
</style>
<div class="brandbar"></div>
@if ($brandLogo)
    <img src="{{ $brandLogo }}" alt="" style="max-height:44pt; max-width:170pt; margin-bottom:6pt;">
@endif
