@extends('layouts.app')
@section('title', 'Statistiques')

@section('content')
@php
    $link = fn (array $change) => route('statistics', array_filter($change + ['days' => $days, 'service' => $service, 'section' => $selected]));
    $delta = $count - $previous;
    $comparisonPeak = max(1, $comparison->max(fn ($r) => $r['pro'] + $r['perso']));
    $peoplePeak = max(1, $people->max('minutes'));
@endphp
<div class="hero">
    <div>
        <div class="eyebrow">{{ $days }} derniers jours</div>
        <h1>Les <span>statistiques</span></h1>
        <p>{{ $scopeLabel }}</p>
    </div>
</div>

<div class="stack" style="gap:10px;margin-bottom:18px">
    <div><div class="segmented">
        @foreach ($periods as $period)<a href="{{ $link(['days' => $period]) }}" @class(['active' => $period === $days])>{{ $period }} jours</a>@endforeach
    </div></div>

    @if ($services->isNotEmpty())
        <div class="level">
            <span class="level-name">{{ $services->contains('is_cell', true) ? 'Service ou cellule' : 'Service' }}</span>
            <div class="segmented">
                <a href="{{ $link(['service' => null, 'section' => null]) }}" @class(['active' => ! $service])>Tout le département</a>
                @foreach ($services as $item)<a href="{{ $link(['service' => $item->id, 'section' => null]) }}" @class(['active' => $service === $item->id])>{{ $item->name }}</a>@endforeach
            </div>
        </div>
    @endif

    @if ($sections->count() > 1 || ($service && $sections->count()))
        <div class="level">
            <span class="level-name">Section</span>
            <div class="segmented">
                <a href="{{ $link(['section' => null]) }}" @class(['active' => ! $selected])>Toutes les sections</a>
                @foreach ($sections as $section)<a href="{{ $link(['section' => $section->id]) }}" @class(['active' => $selected === $section->id])>{{ $section->name }}</a>@endforeach
            </div>
        </div>
    @endif
</div>

<div class="kpis">
    <div class="card kpi"><span class="muted">Départs</span><strong>{{ $count }}</strong>
        <span class="small muted">{{ $delta === 0 ? 'Autant que' : ($delta > 0 ? '▲ '.$delta.' de plus que' : '▼ '.abs($delta).' de moins que') }} les {{ $days }} jours d'avant</span></div>
    <div class="card kpi"><span class="muted">Temps de travail à l'extérieur</span><strong>{{ $totalTime }}</strong><span class="small muted">{{ $averageTime }} en moyenne par départ</span></div>
    <div class="card kpi"><span class="muted">Retours en retard</span><strong>{{ $finished ? round($late / $finished * 100).' %' : '—' }}</strong><span class="small muted">{{ $late }} sur {{ $finished }} retour(s) confirmé(s){{ $unconfirmed ? ' · '.$unconfirmed.' non confirmé(s)' : '' }}</span></div>
    <div class="card kpi"><span class="muted">Demandes personnelles</span><strong>{{ array_sum($requests) }}</strong>
        <span class="small muted">@foreach ($requests as $label => $value){{ $label }} : {{ $value }}{{ $loop->last ? '' : ' · ' }}@endforeach</span></div>
</div>

@if ($count === 0)
    <div class="empty"><span class="ring"></span><strong>Aucun départ sur cette période</strong>Choisissez une période plus longue ou une autre section.</div>
@else
    <section class="card">
        <div class="chart-head">
            <div><h2>Départs {{ $days > 30 ? 'par semaine' : 'par jour' }}</h2><div class="muted small">{{ $split['pro'] }} professionnel(s), {{ $split['perso'] }} personnel(s)</div></div>
            @include('partials.keys')
        </div>
        @include('partials.columns', ['columns' => $timeline])
        <details class="filters" style="margin-top:16px">
            <summary class="small">Voir le tableau des valeurs</summary>
            <div class="scroll"><table class="data-table">
                <thead><tr><th>Période</th><th>Professionnel</th><th>Personnel</th></tr></thead>
                <tbody>@foreach ($timeline as $column)<tr><td>{{ $column['label'] }}</td><td>{{ $column['pro'] }}</td><td>{{ $column['perso'] }}</td></tr>@endforeach</tbody>
            </table></div>
        </details>
    </section>

    <div class="panels">
        {{-- Une cellule n'a pas de sections : il n'y a rien à comparer. --}}
        @if ($comparison->isNotEmpty())
        <section class="card">
            <div class="chart-head"><div><h2>{{ $overview ? ($services->contains('is_cell', true) ? 'Par service et cellule' : 'Par service') : 'Par section' }}</h2><div class="muted small">Nombre de départs</div></div>@include('partials.keys')</div>
            @foreach ($comparison as $row)
                <div class="hbar" tabindex="0" data-tip="{{ $row['label'] }}&#10;Professionnel : {{ $row['pro'] }}&#10;Personnel : {{ $row['perso'] }}">
                    <div class="name">{{ $row['label'] }}<small>{{ $row['sub'] }}</small></div>
                    <div class="track">
                        @if ($row['pro'])<i style="width: {{ $row['pro'] / $comparisonPeak * 100 }}%"></i>@endif
                        @if ($row['perso'])<i class="perso" style="width: {{ $row['perso'] / $comparisonPeak * 100 }}%"></i>@endif
                    </div>
                    <div class="value">{{ $row['pro'] + $row['perso'] }}</div>
                </div>
            @endforeach
        </section>
        @endif

        <section class="card">
            <div class="chart-head"><div><h2>Temps dehors par personne</h2><div class="muted small">Les {{ $people->count() }} cumuls les plus élevés</div></div>@include('partials.keys')</div>
            @foreach ($people as $row)
                <div class="hbar" tabindex="0" data-tip="{{ $row['label'] }}&#10;{{ $row['count'] }} départ(s), {{ $row['time'] }}">
                    <div class="name">{{ $row['label'] }}<small>{{ $row['count'] }} départ(s)</small></div>
                    <div class="track">
                        @if ($row['pro'])<i style="width: {{ $row['pro'] / $peoplePeak * 100 }}%"></i>@endif
                        @if ($row['perso'])<i class="perso" style="width: {{ $row['perso'] / $peoplePeak * 100 }}%"></i>@endif
                    </div>
                    <div class="value">{{ $row['time'] }}</div>
                </div>
            @endforeach
        </section>
    </div>

    <section class="card" style="margin-top:20px">
        <div class="chart-head"><div><h2>À quelle heure part-on ?</h2><div class="muted small">Nombre de départs selon l'heure</div></div>@include('partials.keys')</div>
        @include('partials.columns', ['columns' => $hours])
    </section>
@endif
@endsection
