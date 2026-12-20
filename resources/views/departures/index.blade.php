@extends('layouts.app')
@section('title', 'Historique')

@section('content')
@php
    $me = auth()->user();
    $active = collect($filters)->except(['status', 'service'])->filter()->count();
    $query = fn (?string $status) => route('departures.index', array_filter(['status' => $status] + $filters));
@endphp
<div class="hero"><div><div class="eyebrow">Suivi</div><h1>Historique des <span>départs</span></h1><p>{{ $departures->total() }} résultat{{ $departures->total() > 1 ? 's' : '' }}</p></div></div>

@if ($services->isNotEmpty())
    <div class="level" style="margin-bottom:10px">
        <span class="level-name">{{ $services->contains('is_cell', true) ? 'Service ou cellule' : 'Service' }}</span>
        <div class="segmented">
            <a href="{{ route('departures.index', array_filter(\Illuminate\Support\Arr::except($filters, ['service', 'section']))) }}" @class(['active' => empty($filters['service'])])>Tout le département</a>
            @foreach ($services as $item)<a href="{{ route('departures.index', array_filter(['service' => $item->id] + \Illuminate\Support\Arr::except($filters, ['section']))) }}" @class(['active' => (int) ($filters['service'] ?? 0) === $item->id])>{{ $item->name }}</a>@endforeach
        </div>
    </div>
@endif

<div class="segmented" style="margin-bottom:14px">
    <a href="{{ $query(null) }}" @class(['active' => empty($filters['status'])])>Tous</a>
    @foreach (\App\Enums\DepartureStatus::cases() as $status)
        <a href="{{ $query($status->value) }}" @class(['active' => ($filters['status'] ?? '') === $status->value])>{{ $status->label() }}</a>
    @endforeach
</div>

<details class="card filters" @if ($active) open @endif>
    <summary>@include('partials.icon', ['name' => 'filter']) Filtres avancés @if ($active)<span class="bubble">{{ $active }}</span>@endif</summary>
    <form method="get" class="form-grid">
        @if (! empty($filters['status']))<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
        @if (! empty($filters['service']))<input type="hidden" name="service" value="{{ $filters['service'] }}">@endif
        <div class="field"><label for="q">Nom</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}"></div>
        <div class="field"><label for="type">Type</label>
            <select id="type" name="type"><option value="">Tous</option>
                @foreach (\App\Enums\DepartureType::cases() as $type)<option value="{{ $type->value }}" @selected(($filters['type'] ?? '') === $type->value)>{{ $type->label() }}</option>@endforeach
            </select>
        </div>
        @if ($sections->isNotEmpty())
        <div class="field"><label for="section">Section</label>
            <select id="section" name="section"><option value="">Toutes</option>
                @foreach ($sections as $section)<option value="{{ $section->id }}" @selected((int) ($filters['section'] ?? 0) === $section->id)>{{ $section->name }}</option>@endforeach
            </select>
        </div>
        @endif
        <div class="field"><label for="from">Du</label><input id="from" type="date" name="from" data-fr-date value="{{ $filters['from'] ?? '' }}"></div>
        <div class="field"><label for="to">Au</label><input id="to" type="date" name="to" data-fr-date value="{{ $filters['to'] ?? '' }}"></div>
        <div class="row" style="align-self:end"><button class="btn btn-dark">Appliquer</button><a class="btn" href="{{ route('departures.index') }}">Effacer</a></div>
    </form>
</details>

@forelse ($departures->groupBy(fn ($d) => $d->created_at->format('Y-m-d')) as $items)
    @php $date = $items->first()->created_at; @endphp
    <h3 class="day">{{ $date->isToday() ? "Aujourd'hui" : ($date->isYesterday() ? 'Hier' : $date->translatedFormat('l j F Y')) }}</h3>
    <div class="card feed">
        @foreach ($items as $departure)
            @php
                $details = $departure->detailsVisibleTo($me);
                $personal = $departure->type->value === 'personnel';
            @endphp
            <div @class(['entry', 'personnel' => $personal])>
                <div class="who">
                    @include('partials.avatar', ['user' => $departure->user, 'class' => $personal ? 'perso' : 'out'])
                    <div><strong>{{ $departure->user->name }}</strong><div class="muted small">{{ $departure->unitName() }}</div></div>
                </div>
                <div>
                    @if ($details)
                        <strong>{{ $departure->destination ?: $departure->reason }}</strong>
                        @if ($departure->destination)<div class="muted small">{{ $departure->reason }}</div>@endif
                        @if ($departure->refusal_reason)<div class="error">Refus : {{ $departure->refusal_reason }}</div>@endif
                    @else
                        <span class="muted">Sortie personnelle</span>
                    @endif
                </div>
                <div>
                    <div class="time">{{ ($departure->departed_at ?? $departure->planned_start_at)?->format('H:i') ?? '--:--' }} → {{ ($departure->returned_at ?? $departure->expected_return_at)?->format('H:i') ?? '--:--' }}</div>
                    <div class="muted small">
                        @if ($departure->return_unconfirmed) Clôturé à la fin de journée
                        @elseif ($departure->returned_at && $departure->departed_at) Durée {{ \App\Models\Departure::duration($departure->workedMinutes()) }}
                        @elseif ($departure->expected_return_at) Retour prévu le {{ $departure->expected_return_at->format('d/m') }}
                        @else En cours, retour non signalé @endif
                    </div>
                </div>
                <div class="end">
                    <span class="badge b-{{ $departure->status->value }}">{{ $departure->status->label() }}</span>
                    <div class="muted small">{{ $departure->type->label() }}</div>
                    @if ($departure->return_unconfirmed)
                        <span class="badge b-retard">Retour non confirmé</span>
                        @if ($departure->isManagedBy($me))
                            <form method="post" action="{{ route('departures.correct', $departure) }}" class="mark-back">
                                @csrf
                                <select name="time" aria-label="Heure réelle du retour" data-grid required>
                                    <option value="">Heure réelle…</option>
                                    @for ($t = $departure->departed_at->copy()->ceilMinutes(15); $t <= $departure->closingTime(); $t->addMinutes(15))
                                        <option value="{{ $t->format('H:i') }}">{{ $t->format('H\hi') }}</option>
                                    @endfor
                                </select>
                                <button class="btn btn-sm btn-dark">Corriger</button>
                            </form>
                        @endif
                    @endif
                    @if ($details && $departure->validator)<div class="muted small">validé par {{ $departure->validator->name }}</div>@endif
                    @if ($departure->canGetAuthorizationBy($me))<div style="margin-top:6px"><a class="btn btn-sm" href="{{ $departure->authorizationUrlFor(auth()->user()) }}">@include('partials.icon', ['name' => 'download']) Fiche d'autorisation</a></div>@endif
                    @if ($departure->closer)<div class="muted small">retour saisi par {{ $departure->closer->name }}</div>@endif
                    @if ($departure->extended_minutes)<div class="muted small">prolongé de {{ \App\Models\Departure::duration($departure->extended_minutes) }}</div>@endif
                </div>
            </div>
        @endforeach
    </div>
@empty
    <div class="empty" style="margin-top:18px"><span class="ring"></span><strong>Aucun départ</strong>Rien ne correspond à ces critères.</div>
@endforelse
@include('partials.pager', ['paginator' => $departures])
@endsection
