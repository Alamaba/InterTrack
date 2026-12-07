@extends('layouts.app')
@section('title', 'Intérim')

@section('content')
@php
    // Un chef n'a que son propre poste : le formulaire est affiché directement.
    $single = $posts->count() === 1;
    $day = fn ($date) => $date->translatedFormat('l j F');
@endphp
<div class="hero">
    <div>
        <div class="eyebrow">Absence ou congé</div>
        <h1>{{ $single ? 'Votre' : 'Les' }} <span>intérim{{ $single ? '' : 's' }}</span></h1>
        <p>L'intérimaire reçoit et valide les demandes pendant la période. Le chef garde ses droits.</p>
    </div>
</div>

@if ($hasCells)
    <div class="notice info" style="margin-bottom:18px">Les cellules n'ont pas d'intérim : en l'absence d'un responsable, vous validez directement.</div>
@endif

@if ($posts->isEmpty())
    <div class="empty"><span class="ring"></span><strong>Aucun poste à remplacer</strong>Créez d'abord des services et des sections.</div>
@endif

<div @class(['posts', 'single' => $single])>
    @foreach ($posts as $post)
        @php $current = $post['current']; @endphp
        <section @class(['card', 'post', 'covered' => $current])>
            <header class="row between">
                <div><div class="eyebrow">{{ $post['role'] }}</div><h2>{{ $post['unit'] }}</h2></div>
                <span @class(['badge', 'b-present' => $current, 'b-neutral' => ! $current])>{{ $current ? 'Intérim en cours' : 'Pas d\'intérim' }}</span>
            </header>

            <div class="swap">
                <div class="who">
                    @if ($post['holder'])
                        @include('partials.avatar', ['user' => $post['holder'], 'class' => ''])
                        <div><strong>{{ $post['holder']->is($me) ? 'Vous' : $post['holder']->name }}</strong><div class="muted small">Titulaire</div></div>
                    @else
                        <span class="avatar vacant">?</span><div><strong>Poste vacant</strong><div class="muted small">Aucun titulaire</div></div>
                    @endif
                </div>
                @if ($current)
                    <span class="arrow">@include('partials.icon', ['name' => 'send'])</span>
                    <div class="who">
                        @include('partials.avatar', ['user' => $current->user, 'class' => 'out'])
                        <div><strong>{{ $current->user->name }}</strong><div class="muted small">Intérimaire</div></div>
                    </div>
                @endif
            </div>

            @if ($current)
                @php
                    $total = (int) $current->starts_on->diffInDays($current->ends_on) + 1;
                    $done = (int) $current->starts_on->diffInDays(today()) + 1;
                    $left = $total - $done;
                @endphp
                <div>
                    <div class="row between small"><span>Jusqu'au <strong>{{ $day($current->ends_on) }}</strong> inclus</span><span class="muted">{{ $left === 0 ? 'Dernier jour' : 'encore '.$left.' jour'.($left > 1 ? 's' : '') }}</span></div>
                    <div class="bar"><i style="width: {{ round($done / $total * 100) }}%"></i></div>
                </div>
                <form method="post" action="{{ route('interim.destroy', $current) }}" data-confirm="Mettre fin à l'intérim de {{ $current->user->name }} ?">@csrf @method('DELETE')<button class="btn btn-danger btn-sm">Terminer maintenant</button></form>
            @endif

            @foreach ($post['planned'] as $planned)
                <div class="planned row between">
                    <div class="small"><span class="badge b-en_attente">Prévu</span> <strong>{{ $planned->user->name }}</strong>, du {{ $planned->starts_on->format('d/m') }} au {{ $planned->ends_on->format('d/m') }}</div>
                    <form method="post" action="{{ route('interim.destroy', $planned) }}" data-confirm="Annuler l'intérim prévu de {{ $planned->user->name }} ?">@csrf @method('DELETE')<button class="btn btn-sm">Annuler</button></form>
                </div>
            @endforeach

            @if ($post['candidates']->isEmpty())
                <p class="muted small">Personne à désigner : {{ $post['section'] ? 'aucun agent dans cette section' : 'aucun chef de section dans ce service' }}.</p>
            @elseif (! $single)
                <button type="button" class="btn {{ $current ? '' : 'btn-primary' }}" data-open="interim-{{ $post['key'] }}">@include('partials.icon', ['name' => 'plus']) {{ $current ? 'Prévoir la suite' : 'Désigner un intérim' }}</button>
            @endif
        </section>

        @if ($post['candidates']->isNotEmpty())
            @if ($single)
                <section class="card">@include('partials.interim-form')</section>
            @else
                <dialog id="interim-{{ $post['key'] }}" @if (old('position') === $post['key'] && $errors->any()) data-autoopen @endif>
                    <div class="dialog-head">
                        <div><div class="eyebrow">{{ $post['role'] }}</div><h2>{{ $post['unit'] }}</h2></div>
                        <button type="button" class="iconbtn" data-close aria-label="Fermer">@include('partials.icon', ['name' => 'close'])</button>
                    </div>
                    <div class="dialog-body">@include('partials.interim-form')</div>
                </dialog>
            @endif
        @endif
    @endforeach
</div>

@if ($history->isNotEmpty())
    <details class="card filters" style="margin-top:22px">
        <summary>@include('partials.icon', ['name' => 'clock']) Intérims passés <span class="bubble">{{ $history->count() }}</span></summary>
        @foreach ($history as $past)
            <div class="planned row between small">
                <div><strong>{{ $past->user->name }}</strong> · {{ $past->position() }}</div>
                <div class="muted">du {{ $past->starts_on->format('d/m/Y') }} au {{ ($past->ended_at ?? $past->ends_on)->format('d/m/Y') }}</div>
            </div>
        @endforeach
    </details>
@endif
@endsection
