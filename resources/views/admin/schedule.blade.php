@extends('layouts.app')
@section('title', 'Horaires')

@section('content')
@php $today = \App\Support\WorkCalendar::get()->periodFor(now()); @endphp
<div class="hero"><div><div class="eyebrow">Administration</div><h1>Les <span>horaires</span></h1><p>Travail du dimanche au jeudi. Aujourd'hui : {{ $today->name }}, {{ $today->summary() }}.</p></div></div>

<div class="stack">
    @foreach ($periods as $period)
        <details class="card filters">
            <summary>@include('partials.icon', ['name' => 'clock'])
                <span class="grow">{{ $period->name }}<span class="muted small" style="display:block;font-weight:400">{{ $period->summary() }}@unless ($period->is_default) · du {{ $period->starts_on->format('d/m/Y') }} au {{ $period->ends_on->format('d/m/Y') }}@endunless</span></span>
                <span class="btn btn-sm">Modifier</span>
            </summary>
            <form method="post" action="{{ route('admin.schedule.update', $period) }}" class="stack">
                @csrf @method('PUT')
                @include('admin.period-fields')
                <div><button class="btn btn-primary">Enregistrer</button></div>
            </form>
            @unless ($period->is_default)
                <form method="post" action="{{ route('admin.schedule.destroy', $period) }}" data-confirm="Supprimer la période « {{ $period->name }} » ?" style="margin-top:12px">@csrf @method('DELETE')<button class="btn btn-sm btn-danger">Supprimer la période</button></form>
            @endunless
        </details>
    @endforeach

    <details class="card filters">
        <summary>@include('partials.icon', ['name' => 'plus']) Ajouter une période spéciale (été, autre)</summary>
        <form method="post" action="{{ route('admin.schedule.store') }}" class="stack">
            @csrf
            @include('admin.period-fields', ['period' => new \App\Models\WorkPeriod])
            <div><button class="btn btn-primary">Ajouter la période</button></div>
        </form>
    </details>
</div>

<div class="section-title"><h2>Jours fériés</h2></div>
<form method="post" action="{{ route('admin.holidays.store') }}" class="card form-grid" style="margin-bottom:18px">
    @csrf
    <div class="field"><label for="day">Date</label><input id="day" type="date" name="day" data-fr-date></div>
    <div class="field"><label for="holiday_name">Nom</label><input id="holiday_name" name="holiday_name" required maxlength="80"></div>
    <div style="align-self:end"><button class="btn btn-primary btn-block">Ajouter</button></div>
</form>
@if ($holidays->isEmpty())
    <div class="empty">Aucun jour férié enregistré cette année.</div>
@else
    <div class="grid">
        @foreach ($holidays as $holiday)
            <div class="card row between">
                <div><strong>{{ $holiday->name }}</strong><div class="muted small">{{ $holiday->day->translatedFormat('l j F Y') }}</div></div>
                <form method="post" action="{{ route('admin.holidays.destroy', $holiday) }}" data-confirm="Retirer « {{ $holiday->name }} » ?">@csrf @method('DELETE')<button class="btn btn-sm btn-danger">Retirer</button></form>
            </div>
        @endforeach
    </div>
@endif
@endsection
