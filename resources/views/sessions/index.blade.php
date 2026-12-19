@extends('layouts.app')
@section('title', 'Ouverture de session')

@section('content')
@php
    $me = auth()->user();
    $labels = ['pending' => ['À envoyer', 'b-en_attente'], 'sent' => ['Transmise', 'b-present'], 'cancelled' => ['Retirée', 'b-neutral'], 'expired' => ['Expirée', 'b-neutral']];
    $team = config('access.team');
@endphp
<div class="hero">
    <div>
        <div class="eyebrow">Hors des heures de travail</div>
        <h1>Ouverture de <span>session</span></h1>
        <p>Soir ou week-end : la demande se dépose avant {{ config('access.cutoff') }} (le jeudi pour le week-end). À cette heure, {{ $team }} reçoit un courriel avec toutes les demandes du jour.</p>
    </div>
    @if ($me->role->canDeclare())
        <a class="btn btn-primary btn-lg hero-action" href="{{ route('sessions.create') }}">@include('partials.icon', ['name' => 'plus']) Nouvelle demande</a>
    @endif
</div>

@php
    // Une ligne par jour : le détail s'ouvre dans une seule page.
    $sections = array_filter(['Demandes de l\'équipe' => $days, 'Mes demandes' => $mine], fn ($d) => $d !== null);
@endphp
@foreach ($sections as $title => $groups)
    <div class="section-title"><h2>{{ $title }}</h2></div>
    @if ($groups->isEmpty())
        <div class="empty"><span class="ring"></span><strong>Aucune demande</strong>{{ $title === 'Mes demandes' ? 'Votre première demande d\'ouverture de session apparaîtra ici.' : 'Les demandes de votre équipe apparaîtront ici, jour par jour.' }}</div>
    @else
        <div class="card list">
            @foreach ($groups as $date => $requests)
                @php
                    $day = \Carbon\Carbon::parse($date);
                    $count = $requests->sum(fn ($r) => count($r->agents));
                    $pending = $requests->contains(fn ($r) => $r->status === 'pending');
                    $state = $requests->contains(fn ($r) => $r->status === 'sent') ? 'sent' : ($pending ? 'pending' : $requests->first()->status);
                @endphp
                <div class="item leave-item">
                    <div><strong>{{ ucfirst($day->translatedFormat('l d/m/Y')) }}</strong>
                        <div class="muted small">{{ \App\Models\SessionRequest::kindFor($day) === 'weekend' ? 'Week-end ou jour férié' : 'Après les heures de travail' }}</div></div>
                    <div class="wide"><strong>{{ $count }}</strong> personne{{ $count > 1 ? 's' : '' }}<div class="muted small">{{ $requests->count() }} demande{{ $requests->count() > 1 ? 's' : '' }}</div></div>
                    <div class="wide muted small">{{ $pending ? 'Envoi à '.$team.' le '.\App\Models\SessionRequest::deadlineFor($day)->translatedFormat('l d/m à H:i') : ($state === 'sent' ? 'Transmise à '.$team : '') }}</div>
                    <div><span class="badge {{ $labels[$state][1] ?? 'b-neutral' }}">{{ $labels[$state][0] ?? $state }}</span></div>
                    <div><a class="btn btn-sm" href="{{ route('sessions.day', $date) }}">@include('partials.icon', ['name' => 'search']) Voir le détail</a></div>
                </div>
            @endforeach
        </div>
    @endif
@endforeach
@endsection
