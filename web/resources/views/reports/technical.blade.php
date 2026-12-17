<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8">@include('reports._style')</head>
<body>
<div class="footer">{{ config('app.name') }} · {{ $organization->name }} · {{ __('Confidentiel') }} · {{ $generatedAt->isoFormat('LL') }}</div>
@include('reports._brand')
<p class="muted">{{ __('Rapport technique') }} · {{ $generatedAt->isoFormat('LL') }}</p>
<h1>{{ $organization->name }}</h1>
<p>{{ __('Score : :score/100 (note :grade) · :count problèmes ouverts', ['score' => $score?->score ?? '—', 'grade' => $score?->grade ?? '—', 'count' => $findings->count()]) }}</p>

@foreach ($findings as $f)
    <div class="finding">
        <span class="sev {{ $f->severity->value }}">{{ $f->severity->label() }}</span>
        <strong>{{ $f->localizedTitle() }}</strong>
        <div class="muted">{{ $f->asset?->display_value }} · {{ __('vu la première fois le :date', ['date' => $f->first_seen_at->isoFormat('LL')]) }} · {{ $f->status->label() }}@if ($f->assignee) · {{ $f->assignee->name }}@endif</div>
        <p>{{ $f->localizedSummary() }}</p>
        @if (! empty($f->evidence['suggested_record']))
            <p><strong>{{ __('Enregistrement DNS à publier') }} :</strong> {{ $f->evidence['record_name'] ?? '' }} TXT "{{ $f->evidence['suggested_record'] }}"</p>
        @endif
        <ol>
            @foreach ($playbooks->steps($f->type) as $step)
                <li>{{ $step['title'] }}</li>
            @endforeach
        </ol>
    </div>
@endforeach
</body></html>
