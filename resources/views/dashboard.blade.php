@extends('layouts.app')
@section('title', 'Présence')

@section('content')
@php
    $present = $members->count() - $out->count();
    $ratio = $members->count() ? round($present / $members->count() * 100) : 0;
    $first = \Illuminate\Support\Str::before($me->name.' ', ' ');
    $unit = $me->role === \App\Enums\Role::ChefDepartement ? $me->department?->name : $me->service?->name;
    $status = $mine?->status;
    $state = $calendar->state();
    $next = $state === 'closed' ? $calendar->nextOpening() : null;
@endphp
<div data-autorefresh></div>

@if ($state !== 'open')
    <div class="notice info" style="margin-bottom:16px">
        @if ($state === 'break') Pause en cours : le temps ne compte pas jusqu'à la reprise.
        @else {{ $calendar->holidayName(now()) ? 'Jour férié : '.$calendar->holidayName(now()).'.' : 'Service fermé.' }} Aucun départ ne peut être signalé.
        @endif
    </div>
@endif

<section class="hero">
    <div>
        <div class="eyebrow">{{ now()->translatedFormat('l j F') }} · {{ $unit }}</div>
        <h1>Bonjour, <span>{{ $first }}</span></h1>
        @if (! $me->role->canDeclare())
            <p>{{ $out->isEmpty() ? 'Toute votre équipe est présente.' : $out->count().' personne(s) à l\'extérieur en ce moment.' }}</p>
        @elseif (! $mine && $state === 'closed')
            <span class="pill"><span class="dot wait"></span> Hors des heures de travail</span>
            <p style="margin-top:10px">{{ $next ? 'Reprise '.$next->translatedFormat('l j F \à H:i').'.' : 'Aucune reprise prévue.' }}</p>
        @elseif (! $mine)
            <span class="pill"><span class="dot"></span> Vous êtes au bureau</span>
            <p style="margin-top:10px">Prévenez votre service avant de partir.</p>
            <a class="btn btn-primary btn-lg" href="{{ route('departures.create') }}" data-open="leave">@include('partials.icon', ['name' => 'send']) Je pars</a>
        @elseif ($status === \App\Enums\DepartureStatus::EnAttente)
            <span class="pill"><span class="dot wait"></span> En attente de validation</span>
            <p style="margin-top:10px">{{ $mine->reason }} · retour prévu à {{ $mine->expected_return_at->format('H:i') }}. Ne partez pas avant l'accord de votre chef.</p>
            <form method="post" action="{{ route('departures.cancel', $mine) }}" data-confirm="Annuler votre demande ?">@csrf<button class="btn btn-ghost">Annuler la demande</button></form>
        @else
            <span class="pill"><span class="dot away"></span> {{ $mine->type->label() }} · depuis {{ $mine->departed_at->format('H:i') }}</span>
            <p style="margin-top:10px">{{ $mine->destination ?: $mine->reason }} · <strong data-until="{{ $mine->expected_return_at->timestamp }}" data-late="{{ $mine->lateMinutes() }}">retour à {{ $mine->expected_return_at->format('H:i') }}</strong></p>
            <form method="post" action="{{ route('departures.return', $mine) }}">@csrf<button class="btn btn-primary btn-lg">@include('partials.icon', ['name' => 'check']) Je suis rentré(e)</button></form>
            @if (! $mine->canBeExtended())
                <p class="small" style="margin-top:14px">Retour prévu à la fin de la journée : confirmez-le avant de partir.</p>
            @elseif ($mine->extension_requested)
                <p class="small" style="margin-top:14px">Prolongation de {{ \App\Models\Departure::duration($mine->extension_requested) }} en attente de validation.</p>
            @else
                <form method="post" action="{{ route('departures.extend', $mine) }}" class="extend">
                    @csrf
                    <span class="small">{{ $mine->type->value === 'personnel' ? 'Demander plus de temps' : 'Besoin de plus de temps ?' }}</span>
                    <input name="extension_note" maxlength="150" placeholder="Raison (facultatif)" aria-label="Raison de la prolongation" data-keep>
                    @foreach ([30, 60, 120] as $minutes)<button class="btn btn-ghost btn-sm" name="minutes" value="{{ $minutes }}">+ {{ \App\Models\Departure::duration($minutes) }}</button>@endforeach
                </form>
            @endif
        @endif
    </div>
    <div class="meter">
        <div class="gauge" style="--p: {{ $ratio }}" role="img" aria-label="{{ $present }} présents sur {{ $members->count() }}">
            <div><strong>{{ $ratio }}%</strong><small>présents</small></div>
        </div>
        <div class="legend">
            <div><span class="key"></span> Présents <b>{{ $present }}</b></div>
            <div><span class="key sun"></span> Dehors <b>{{ $out->count() }}</b></div>
            <div><span class="key red"></span> En retard <b>{{ $late }}</b></div>
        </div>
    </div>
</section>

@if ($requests->isNotEmpty())
    <div class="section-title" style="margin-top:0">
        <h2>À valider <span class="bubble">{{ $pendingCount }}</span></h2>
        <a class="btn btn-sm" href="{{ route('validations.index') }}">Tout voir</a>
    </div>
    <div class="grid fill">@foreach ($requests as $departure) <div class="requests-wrap">@include('partials.request')</div> @endforeach</div>
@endif

<div class="section-title" @if ($requests->isEmpty()) style="margin-top:0" @endif><h2>Dehors maintenant <span class="bubble">{{ $out->count() }}</span></h2></div>
@if ($out->isEmpty())
    <div class="empty"><span class="ring"></span><strong>Tout le monde est là</strong>Aucun départ en cours.</div>
@else
    <div class="grid fill">
        @foreach ($out as $person)
            @include('partials.ticket', ['person' => $person, 'departure' => $person->openDeparture])
        @endforeach
    </div>
@endif

<div class="section-title">
    <h2>L'équipe</h2>
    <div class="toolbar">
        <div class="search">@include('partials.icon', ['name' => 'search'])<input type="search" placeholder="Chercher un nom…" aria-label="Chercher un nom" data-search data-keep></div>
        <div class="segmented">
            <button type="button" class="active" data-filter="all">Tous</button>
            <button type="button" data-filter="in">Présents</button>
            <button type="button" data-filter="out">Dehors</button>
        </div>
    </div>
</div>

<div class="empty" data-nomatch hidden><strong>Personne ne correspond</strong>Modifiez la recherche ou le filtre.</div>

@foreach ($services as $service)
    @if ($services->count() > 1)<h3 style="margin:20px 0 12px">{{ $service->name }}</h3>@endif
    <div class="board">
        @forelse ($service->sections as $section)
            @php
                $team = $members->where('section_id', $section->id)->sortBy(fn ($u) => $u->role->value === 'chef_section' ? 0 : 1);
                $in = $team->filter(fn ($u) => $u->openDeparture?->status !== \App\Enums\DepartureStatus::EnCours)->count();
            @endphp
            <div class="card team" data-team>
                <header>
                    <div class="row between"><h3>{{ $section->name }}</h3><span class="small muted"><strong>{{ $in }}</strong> / {{ $team->count() }} présents</span></div>
                    <div class="bar"><i style="width: {{ $team->count() ? round($in / $team->count() * 100) : 0 }}%"></i></div>
                </header>
                @forelse ($team as $person)
                    @php
                        $current = $person->openDeparture?->status === \App\Enums\DepartureStatus::EnCours ? $person->openDeparture : null;
                        $personal = $current?->type->value === 'personnel';
                    @endphp
                    <div class="person" data-person="{{ $person->name }}" data-state="{{ $current ? 'out' : 'in' }}">
                        @include('partials.avatar', ['user' => $person, 'class' => 'presence'.($personal ? ' perso' : ($current ? ' out' : ''))])
                        <div class="grow">
                            <strong>{{ $person->name }}{{ $person->is($me) ? ' (vous)' : '' }}</strong>
                            <div class="muted small">{{ $person->role->label() }}</div>
                        </div>
                        @if ($current)
                            <span class="badge b-{{ $current->type->value }}">{{ $current->type->label() }} · {{ $current->expected_return_at->format('H:i') }}</span>
                        @endif
                        @if ($person->phone && ! $person->is($me))
                            <a class="call" href="tel:{{ $person->phone }}" title="{{ $person->phone }}" aria-label="Appeler {{ $person->name }}">@include('partials.icon', ['name' => 'phone'])</a>
                        @endif
                    </div>
                @empty
                    <p class="muted small person">Aucun membre.</p>
                @endforelse
            </div>
        @empty
            <div class="empty">Aucune section dans ce service.</div>
        @endforelse
    </div>
@endforeach
@endsection
