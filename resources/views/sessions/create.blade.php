@extends('layouts.app')
@section('title', 'Ouverture de session')

@section('content')
@php
    $me = auth()->user();
    $chosen = (array) old('agents', [$me->id]);
@endphp
<div class="hero">
    <div><div class="eyebrow">Hors des heures de travail</div><h1>Ouverture de <span>session</span></h1>
    <p>Pour travailler après les heures ou pendant le week-end : vos chefs voient la demande, et {{ config('access.team') }} reçoit un courriel à {{ $cutoff }}.</p></div>
</div>

<form method="post" action="{{ route('sessions.store') }}" class="card stack" style="max-width:760px" data-session
      data-holidays='@json($holidays)' data-workdays='@json($workdays)' data-cutoff="{{ $cutoff }}" @if ($relax) data-relax @endif data-closes='@json($closes)'>
    @csrf

    @if ($relax)<div class="notice info">Mode essai : l'heure limite et l'heure de fin du travail ne sont pas contrôlées. Le courriel part dès la minute suivante.</div>@endif
    <div class="field">
        <label for="work_date">Jour du travail</label>
        <input id="work_date" type="date" name="work_date" data-fr-date data-min="{{ today()->format('Y-m-d') }}" value="{{ old('work_date') }}" required>
        <span class="muted small" data-session-note role="status">Choisissez le jour : le type de demande et l'heure limite s'affichent.</span>
    </div>

    <div class="field"><label for="reason">Motif</label><input id="reason" name="reason" maxlength="300" value="{{ old('reason') }}" required placeholder="Ex. : migration de la base, clôture mensuelle…"><span class="muted small">Visible par vos chefs, il n'est pas transmis à {{ config('access.team') }}.</span></div>

    <div class="field" role="group" aria-labelledby="hours-label">
        <label id="hours-label">{{ $team->count() > 1 ? 'Personnes et heures' : 'Mes heures' }}</label>
        <div class="stack" style="gap:10px">
            @foreach ($team as $person)
                @php $on = $team->count() === 1 || in_array($person->id, $chosen); @endphp
                <div class="session-row" data-session-row>
                    <label class="switch"><input type="checkbox" name="agents[]" value="{{ $person->id }}" @checked($on) @disabled($team->count() === 1)> <span>{{ mb_convert_case(mb_strtolower($person->name), MB_CASE_TITLE) }} <span class="muted small">({{ $person->username }}){{ $person->is($me) ? ' · moi' : '' }}</span></span></label>
                    <span class="session-times">
                        <span class="tlabel">de</span> <input type="text" data-fr-time name="hours[{{ $person->id }}][starts_at]" value="{{ old('hours.'.$person->id.'.starts_at') }}" @disabled(! $on)>
                        <span class="tlabel">à</span> <input type="text" data-fr-time name="hours[{{ $person->id }}][ends_at]" value="{{ old('hours.'.$person->id.'.ends_at') }}" @disabled(! $on)>
                    </span>
                </div>
            @endforeach
            @if ($team->count() === 1)<input type="hidden" name="agents[]" value="{{ $me->id }}">@endif
        </div>
        <span class="session-error" data-session-error role="alert" hidden></span>
        @if ($team->count() > 1)<span class="muted small">Chacun a ses heures. La première heure saisie est reprise pour les autres lignes vides.</span>@endif
    </div>

    <div class="row"><button class="btn btn-primary btn-lg">Envoyer la demande</button><a class="btn btn-lg" href="{{ route('sessions.index') }}">Retour</a></div>
</form>
@endsection
