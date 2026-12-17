<x-mail::message>
# {{ __('Votre exposition en ligne') }}

@if ($simulated)
> **{{ __('Mode démonstration :') }}** {{ __('ces résultats sont simulés, aucune donnée réelle n’a été consultée.') }}
@endif

**{{ __('Score d’exposition : :score/100, note :grade', ['score' => $score, 'grade' => $grade]) }}**

@if ($breachCount === 0)
{{ __('Bonne nouvelle : votre adresse n’apparaît dans aucune fuite de données connue de nos sources.') }}
@else
{{ trans_choice('Votre adresse apparaît dans :count fuite de données.|Votre adresse apparaît dans :count fuites de données.', $breachCount) }}

@if (count($topFindings))
**{{ __('Les plus importantes :') }}**

@foreach ($topFindings as $f)
- {{ $f['title'] }} ({{ __('gravité :severity', ['severity' => mb_strtolower($f['severity'])]) }})
@endforeach
@endif

@if (count($dataTypes))
**{{ __('Types de données exposées :') }}** {{ mb_strtolower(implode(', ', $dataTypes)) }}.
@endif
@endif

@if (count($actions))
**{{ __('Vos 3 premières actions :') }}**

@foreach ($actions as $i => $a)
{{ $i + 1 }}. {{ $a }}
@endforeach
@endif

<x-mail::button :url="$claimUrl">
{{ __('Voir le détail et activer la surveillance') }}
</x-mail::button>

{{ __('Ce lien crée votre compte gratuit (adresse déjà vérifiée) et reste valable 7 jours.') }}

{{ __('Vous recevez cet email parce que quelqu’un a lancé une analyse de cette adresse sur notre site. Les résultats ne sont envoyés qu’à cette boîte mail et ne sont jamais affichés en ligne. Sans création de compte, aucune donnée n’est conservée.') }}
</x-mail::message>
