<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8">@include('reports._style')</head>
<body>
<div class="footer">{{ config('app.name') }} · {{ $organization->name }} · {{ __('Confidentiel') }} · {{ $generatedAt->isoFormat('LL') }}</div>
@include('reports._brand')
<p class="muted">{{ __('Synthèse sécurité') }} · {{ $generatedAt->isoFormat('MMMM YYYY') }}</p>
<h1>{{ $organization->name }}</h1>

<table><tr>
    <td style="width:35%">
        <div class="muted">{{ __('Score d’exposition') }}</div>
        <div class="grade {{ $score?->grade }}">{{ $score?->grade ?? '—' }}</div>
        <div>{{ $score ? $score->score.'/100' : '' }}</div>
        @if ($score && $previousScore !== null)
            <div class="muted">{{ __(':delta points par rapport au mois dernier', ['delta' => ($score->score - $previousScore >= 0 ? '+' : '').($score->score - $previousScore)]) }}</div>
        @endif
    </td>
    <td>
        <table class="boxes"><tr>
            @foreach ($bySeverity as $sev => $s)
                <td><div class="n">{{ $s['count'] }}</div><span class="sev {{ $sev }}">{{ $s['label'] }}</span></td>
            @endforeach
        </tr></table>
    </td>
</tr></table>

<h2>{{ __('Ce mois-ci') }}</h2>
<ul>
    <li>{{ trans_choice(':count problème corrigé ce mois-ci.|:count problèmes corrigés ce mois-ci.', $fixedThisMonth) }}</li>
    <li>{{ trans_choice(':count nouveau problème détecté.|:count nouveaux problèmes détectés.', $newThisMonth) }}</li>
    <li>{{ trans_choice(':count salarié a une adresse exposée dans une fuite.|:count salariés ont une adresse exposée dans une fuite.', $employeesAffected) }}</li>
</ul>

<h2>{{ __('Les priorités') }}</h2>
@forelse ($top as $item)
    <div class="finding">
        <span class="sev {{ $item['finding']->severity->value }}">{{ $item['finding']->severity->label() }}</span>
        <strong>{{ $item['finding']->localizedTitle() }}</strong>
        @if ($item['step'])<div class="muted">{{ __('Prochaine étape :') }} {{ $item['step']['title'] }}</div>@endif
    </div>
@empty
    <p>{{ __('Aucun problème ouvert.') }}</p>
@endforelse
</body></html>
