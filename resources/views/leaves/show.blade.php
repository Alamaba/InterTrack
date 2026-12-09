@extends('layouts.app')
@section('title', 'Demande de congé')

@section('content')
@php $me = auth()->user(); $mine = $leave->isOwnedBy($me); @endphp
<div class="hero">
    <div>
        <div class="eyebrow">Demande de congé</div>
        <h1>{{ $mine ? 'Ma demande' : $leave->name }}</h1>
        <p>
            du {{ $leave->starts_on->format('d/m/Y') }} au {{ $leave->ends_on->format('d/m/Y') }} · {{ $leave->working_days }} jour{{ $leave->working_days > 1 ? 's' : '' }} ouvrable{{ $leave->working_days > 1 ? 's' : '' }}
            · @if ($leave->seen_at)consultée par {{ $leave->seenBy?->name ?? 'un chef' }} le {{ $leave->seen_at->format('d/m/Y à H:i') }}@else pas encore consultée @endif
        </p>
    </div>
</div>

<div class="row" style="margin-bottom:18px">
    <a class="btn btn-primary" href="{{ route('leaves.pdf', $leave) }}">@include('partials.icon', ['name' => 'download']) Télécharger le PDF</a>
    <a class="btn" href="{{ route('leaves.pdf', [$leave, 'ouvrir' => 1]) }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'search']) Ouvrir le PDF</a>
    <a class="btn" href="{{ route('leaves.index') }}">Retour</a>
    @if ($mine && ! $leave->seen_at)
        <form method="post" action="{{ route('leaves.destroy', $leave) }}" data-confirm="Retirer cette demande ? Vos chefs ne la verront plus.">
            @csrf @method('DELETE')
            <button class="btn btn-danger">Retirer la demande</button>
        </form>
    @endif
</div>

<div class="sheet-scroll"><div class="sheet-page">@include('leaves.sheet')</div></div>
@endsection
