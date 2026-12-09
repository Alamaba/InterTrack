@extends('layouts.app')
@section('title', 'Congés')

@section('content')
@php $me = auth()->user(); @endphp
<div class="hero">
    <div>
        <div class="eyebrow">Demandes de congé</div>
        <h1>Les <span>congés</span></h1>
        <p>{{ $me->role->canDeclare() ? 'Déposez votre demande : vos chefs la reçoivent, la consultent et la téléchargent.' : 'Les demandes de votre équipe arrivent ici.' }}</p>
    </div>
    @if ($me->role->canDeclare())
        <a class="btn btn-primary btn-lg hero-action" href="{{ route('leaves.create') }}">@include('partials.icon', ['name' => 'plus']) Nouvelle demande</a>
    @endif
</div>

@if ($received)
    <div class="section-title"><h2>Demandes reçues</h2></div>
    @if ($received->isEmpty())
        <div class="empty"><span class="ring"></span><strong>Aucune demande reçue</strong>Les demandes de votre équipe apparaîtront ici.</div>
    @else
        <div class="card list">
            @foreach ($received as $leave)
                <div class="item leave-item">
                    <div class="row" style="flex-wrap:nowrap">@include('partials.avatar', ['user' => $leave->user])<div><strong>{{ $leave->name }}</strong><div class="muted small">{{ $leave->section?->name ?? $leave->service->name }}</div></div></div>
                    <div class="wide">du {{ $leave->starts_on->format('d/m/Y') }}<div class="muted small">au {{ $leave->ends_on->format('d/m/Y') }}</div></div>
                    <div class="wide"><strong>{{ $leave->working_days }}</strong> jour{{ $leave->working_days > 1 ? 's' : '' }} ouvrable{{ $leave->working_days > 1 ? 's' : '' }}<div class="muted small">reprise le {{ $leave->resumes_on->format('d/m/Y') }}</div></div>
                    <div>@if ($leave->seen_at)<span class="badge b-neutral">Consultée</span>@else<span class="badge b-en_attente">Nouvelle</span>@endif</div>
                    <div class="row" style="flex-wrap:nowrap">
                        <a class="btn btn-sm" href="{{ route('leaves.show', $leave) }}">@include('partials.icon', ['name' => 'search']) Visualiser</a>
                        <a class="btn btn-sm" href="{{ route('leaves.pdf', $leave) }}" aria-label="Télécharger le PDF de {{ $leave->name }}">@include('partials.icon', ['name' => 'download']) PDF</a>
                    </div>
                </div>
            @endforeach
        </div>
        @include('partials.pager', ['paginator' => $received])
    @endif
@endif

@if ($me->role->canDeclare())
    <div class="section-title"><h2>Mes demandes</h2></div>
    @if ($mine->isEmpty())
        <div class="empty"><span class="ring"></span><strong>Aucune demande</strong>Votre première demande de congé apparaîtra ici.</div>
    @else
        <div class="card list">
            @foreach ($mine as $leave)
                <div class="item leave-item">
                    <div><strong>du {{ $leave->starts_on->format('d/m/Y') }}</strong><div class="muted small">au {{ $leave->ends_on->format('d/m/Y') }}</div></div>
                    <div class="wide"><strong>{{ $leave->working_days }}</strong> jour{{ $leave->working_days > 1 ? 's' : '' }} ouvrable{{ $leave->working_days > 1 ? 's' : '' }}<div class="muted small">reprise le {{ $leave->resumes_on->format('d/m/Y') }}</div></div>
                    <div class="wide muted small">Envoyée le {{ $leave->created_at->format('d/m/Y à H:i') }}</div>
                    <div>@if ($leave->seen_at)<span class="badge b-present" title="Consultée le {{ $leave->seen_at->format('d/m/Y à H:i') }}">Consultée</span>@else<span class="badge b-neutral">Envoyée</span>@endif</div>
                    <div class="row" style="flex-wrap:nowrap">
                        <a class="btn btn-sm" href="{{ route('leaves.show', $leave) }}">@include('partials.icon', ['name' => 'search']) Voir</a>
                        <a class="btn btn-sm" href="{{ route('leaves.pdf', $leave) }}" aria-label="Télécharger le PDF">@include('partials.icon', ['name' => 'download']) PDF</a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endif
@endsection
