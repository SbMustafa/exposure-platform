<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    @include('reports._style')
    <style>
        .letter { line-height: 1.5; }
        .addr { margin-bottom: 18pt; }
        .right { text-align: right; }
        .subject { font-weight: bold; margin: 16pt 0; }
        .sign { margin-top: 24pt; }
        .ref { font-size: 8pt; color: #64748b; }
    </style>
</head>
<body>
<div class="letter">
    <div class="addr">
        <strong>{{ $name }}</strong><br>
        @if ($city){{ $city }}<br>@endif
        @if ($birthYear){{ __('Année de naissance : :y', ['y' => $birthYear]) }}<br>@endif
        @if ($concerned && $type->value !== 'delisting'){{ __('Donnée concernée : :v', ['v' => $concerned]) }}@endif
    </div>

    <div class="right addr">
        {{ __('À l’attention du Délégué à la protection des données') }}<br>
        <strong>{{ $brokerName }}</strong>@if ($dpoEmail)<br>{{ $dpoEmail }}@endif
    </div>

    <div class="right">{{ $date->isoFormat('LL') }}</div>

    <div class="subject">
        {{ __('Objet : :type au titre de l’:law', ['type' => $type->label(), 'law' => $legalLabel]) }}
    </div>

    <p>{{ __('Madame, Monsieur,') }}</p>

    @switch($type->value)
        @case('erasure')
            <p>{{ __('Conformément à l’:law, je vous demande d’effacer l’ensemble des données à caractère personnel me concernant que votre organisation détient, notamment celles associées à l’identifiant indiqué ci-dessus.', ['law' => $legalLabel]) }}</p>
            @break
        @case('access')
            <p>{{ __('Conformément à l’:law, je vous demande de me communiquer l’ensemble des données à caractère personnel me concernant que vous détenez, leur origine, ainsi que les destinataires auxquels elles ont été communiquées.', ['law' => $legalLabel]) }}</p>
            @break
        @case('objection')
            <p>{{ __('Conformément à l’:law, je m’oppose à tout traitement de mes données à caractère personnel à des fins de prospection, avec effet immédiat.', ['law' => $legalLabel]) }}</p>
            @break
        @case('delisting')
            <p>{{ __('Conformément à l’:law (droit au déréférencement), je vous demande de retirer des résultats de recherche associés à mon nom la page suivante, qui porte atteinte à ma vie privée :', ['law' => $legalLabel]) }}</p>
            @if ($targetUrl)<p><strong>{{ $targetUrl }}</strong></p>@endif
            @break
        @default
            <p>{{ __('Je vous adresse la présente demande au titre de l’:law concernant mes données à caractère personnel.', ['law' => $legalLabel]) }}</p>
    @endswitch

    <p>{{ __('Je vous rappelle que vous disposez d’un délai d’un mois à compter de la réception de cette demande pour y répondre, délai prorogeable de deux mois en cas de complexité, à condition de m’en informer et de m’en indiquer les motifs.') }}</p>

    <p>{{ __('Je vous remercie de me confirmer par écrit la suite donnée à cette demande. À défaut de réponse dans le délai légal, je me réserve le droit de saisir l’autorité de contrôle compétente (la CNIL en France).') }}</p>

    <div class="sign">
        <p>{{ __('Veuillez agréer, Madame, Monsieur, l’expression de mes salutations distinguées.') }}</p>
        <p><strong>{{ $name }}</strong></p>
    </div>

    <p class="ref">{{ __('Référence du dossier : :ref', ['ref' => $reference]) }}</p>
</div>
</body>
</html>
