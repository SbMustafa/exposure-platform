<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    @include('reports._style')
    <style>
        .letter { line-height: 1.5; }
        .addr { margin-bottom: 16pt; }
        .right { text-align: right; }
        .subject { font-weight: bold; margin: 16pt 0; }
        .facts td { border: 1px solid #e2e8f0; }
        .ref { font-size: 8pt; color: #64748b; margin-top: 20pt; }
    </style>
</head>
<body>
<div class="letter">
    <div class="addr">
        <strong>{{ $name }}</strong><br>
        @if ($city){{ $city }}<br>@endif
        @if ($email){{ $email }}@endif
    </div>

    <div class="right addr">
        {{ __('Commission nationale de l’informatique et des libertés (CNIL)') }}<br>
        3 place de Fontenoy – TSA 80715<br>
        75334 Paris Cedex 07
    </div>

    <div class="right">{{ $date->isoFormat('LL') }}</div>

    <div class="subject">{{ __('Objet : plainte pour non-respect de mes droits au titre du RGPD') }}</div>

    <p>{{ __('Madame, Monsieur,') }}</p>

    <p>{{ __('Je souhaite déposer plainte à l’encontre de l’organisme suivant, qui n’a pas donné suite à l’exercice de mes droits sur mes données à caractère personnel.') }}</p>

    <table class="facts">
        <tr><td class="muted">{{ __('Organisme mis en cause') }}</td><td>{{ $respondent }}@if ($country) ({{ $country }})@endif</td></tr>
        <tr><td class="muted">{{ __('Nature de la demande') }}</td><td>{{ $type->label() }} ({{ $legalLabel }})</td></tr>
        @if ($sentAt)<tr><td class="muted">{{ __('Date d’envoi de ma demande') }}</td><td>{{ $sentAt->isoFormat('LL') }}</td></tr>@endif
        @if ($deadlineAt)<tr><td class="muted">{{ __('Échéance légale de réponse') }}</td><td>{{ $deadlineAt->isoFormat('LL') }}</td></tr>@endif
        <tr><td class="muted">{{ __('Référence du dossier') }}</td><td>{{ $reference }}</td></tr>
    </table>

    <p>{{ __('Malgré ma demande et le délai légal d’un mois prévu par le RGPD, l’organisme n’a pas procédé à ce que je demandais ni motivé un refus recevable. Je dispose de l’historique daté de mes échanges et des courriers envoyés, que je tiens à votre disposition à titre de preuve.') }}</p>

    <p>{{ __('En conséquence, je vous demande de bien vouloir instruire cette plainte et d’enjoindre à l’organisme de respecter mes droits.') }}</p>

    <p>{{ __('Je vous prie d’agréer, Madame, Monsieur, l’expression de ma considération distinguée.') }}</p>

    <p><strong>{{ $name }}</strong></p>

    <p class="ref">{{ __('Document pré-rempli à relire et à compléter avant envoi. Pièces à joindre : copie de la demande initiale et de l’éventuelle réponse.') }}</p>
</div>
</body>
</html>
