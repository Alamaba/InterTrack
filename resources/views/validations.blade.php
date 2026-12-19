@extends('layouts.app')
@section('title', 'Validations')

@section('content')
<div class="hero">
    <div>
        <div class="eyebrow">Départs personnels</div>
        <h1><span>{{ $pending->count() }}</span> demande{{ $pending->count() > 1 ? 's' : '' }} à traiter</h1>
        <p>L'approbation enregistre l'heure de départ immédiatement.</p>
    </div>
</div>

@if ($pending->isEmpty())
    <div class="empty"><span class="ring"></span><strong>Tout est traité</strong>Les nouvelles demandes apparaîtront ici.</div>
@else
    <div class="grid fill">@foreach ($pending as $departure) <div class="requests-wrap">@include('partials.request')</div> @endforeach</div>
@endif

@if ($recent->isNotEmpty())
    <div class="section-title"><h2>Mes dernières décisions</h2></div>
    <div class="card feed">
        @foreach ($recent as $departure)
            <div class="entry personnel">
                <div class="who">@include('partials.avatar', ['user' => $departure->user, 'class' => 'perso'])<strong>{{ $departure->user->name }}</strong></div>
                <div class="muted">{{ $departure->reason }}</div>
                <div class="small muted">{{ $departure->validated_at?->format('d/m à H:i') }}</div>
                <div class="end"><span class="badge b-{{ $departure->status->value }}">{{ $departure->status->label() }}</span>
                    @if ($departure->hasAuthorization())<div><a class="btn btn-sm" href="{{ $departure->authorizationUrlFor(auth()->user()) }}">@include('partials.icon', ['name' => 'download']) Fiche d'autorisation</a></div>@endif</div>
            </div>
        @endforeach
    </div>
@endif
@endsection
