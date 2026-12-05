@extends('layouts.app')
@section('title', 'Notifications')

@section('content')
@php $unread = $items->whereNull('read_at')->count(); @endphp
<div class="hero">
    <div><div class="eyebrow">Alertes</div><h1>Vos <span>notifications</span></h1><p>{{ $unread ? $unread.' non lue(s)' : 'Vous êtes à jour.' }}</p></div>
</div>

@if (\App\Support\Push::configured())
    <section class="card row between" style="margin-bottom:18px" data-push-panel>
        <div class="grow">
            <h2>Notifications sur cet appareil</h2>
            <p class="muted small" data-push-status aria-live="polite">Vérification…</p>
        </div>
        <button type="button" class="btn btn-primary" data-push-on hidden>@include('partials.icon', ['name' => 'bell']) Activer</button>
        <button type="button" class="btn" data-push-test hidden>Envoyer un test</button>
        <button type="button" class="btn btn-danger" data-push-off hidden>Désactiver</button>
    </section>
@endif

<div class="row between" style="margin-bottom:16px">
    <label class="switch"><input type="checkbox" data-sound checked> Son à l'arrivée d'une alerte</label>
    @if ($unread)<form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="btn">Tout marquer comme lu</button></form>@endif
</div>

@if ($items->isEmpty())
    <div class="empty"><span class="ring"></span><strong>Aucune notification</strong>Les demandes, réponses et retards apparaîtront ici.</div>
@else
    <div class="card list">
        @foreach ($items as $item)
            <form method="post" action="{{ route('notifications.open', $item->id) }}">
                @csrf
                <button @class(['alert', 'unread' => ! $item->read_at, $item->data['tone']])>
                    <span class="mark">@include('partials.icon', ['name' => ['ok' => 'check', 'late' => 'clock'][$item->data['tone']] ?? 'bell'])</span>
                    <span class="grow"><strong>{{ $item->data['title'] }}</strong><span class="muted small">{{ $item->data['body'] }}</span></span>
                    <span class="muted small">{{ $item->created_at->diffForHumans() }}</span>
                </button>
            </form>
        @endforeach
    </div>
@endif
@endsection
