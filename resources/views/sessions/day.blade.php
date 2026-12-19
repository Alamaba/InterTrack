@extends('layouts.app')
@section('title', 'Ouverture de session')

@section('content')
@php
    $me = auth()->user();
    $team = config('access.team');
    $labels = ['pending' => ['À envoyer', 'b-en_attente'], 'sent' => ['Transmise', 'b-present'], 'expired' => ['Expirée', 'b-neutral']];
    $weekend = \App\Models\SessionRequest::kindFor($day) === 'weekend';
    $pending = $requests->contains(fn ($r) => $r->status === 'pending');
    $sendsAt = \App\Models\SessionRequest::deadlineFor($day);

    // Tout le monde sur une même frise horaire : de l'heure pleine qui précède le premier début à celle qui suit la dernière fin.
    $people = $requests->flatMap(fn ($r) => collect($r->people())->map(fn ($p) => $p + ['request' => $r->id]))
        ->sortBy(fn ($p) => $p['starts_at'].$p['name'])->values();
    $minutes = fn (string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
    $from = intdiv($people->min(fn ($p) => $minutes($p['starts_at'])), 60) * 60;
    $to = (int) ceil($people->max(fn ($p) => $minutes($p['ends_at'])) / 60) * 60;
    if ($to - $from < 180) { $to = min(1440, $from + 180); }
    $span = max(60, $to - $from);
    $step = $span > 720 ? 180 : ($span > 360 ? 120 : 60);
    $hour = fn (int $m) => str_pad((string) intdiv($m, 60), 2, '0', STR_PAD_LEFT).':00';
@endphp

<section class="hero sd-hero">
    <div>
        <div class="eyebrow">Ouverture de session · {{ $weekend ? 'week-end ou jour férié' : 'après les heures de travail' }}</div>
        <h1>{{ ucfirst($day->translatedFormat('l')) }} <span>{{ $day->translatedFormat('j F Y') }}</span></h1>
        @if ($pending)
            <span class="pill"><span class="dot wait"></span> Envoi à {{ $team }} le {{ $sendsAt->translatedFormat('l j F \à H:i') }}</span>
        @else
            <span class="pill"><span class="dot"></span> Transmise à {{ $team }}</span>
        @endif
    </div>
</section>

<div class="row" style="margin-bottom:18px"><a class="btn" href="{{ route('sessions.index') }}">← Retour aux sessions</a></div>

<div class="kpis sd-kpis">
    <div class="card kpi"><span class="muted">Personnes</span><strong>{{ $people->count() }}</strong><span class="small muted">sur {{ $requests->count() }} demande{{ $requests->count() > 1 ? 's' : '' }}</span></div>
    <div class="card kpi"><span class="muted">Première connexion</span><strong>{{ $people->min('starts_at') }}</strong><span class="small muted">{{ $people->sortBy('starts_at')->first()['name'] }}</span></div>
    <div class="card kpi"><span class="muted">Dernière déconnexion</span><strong>{{ $people->max('ends_at') }}</strong><span class="small muted">{{ $people->sortByDesc('ends_at')->first()['name'] }}</span></div>
</div>

<section class="card sd-plan">
    <div class="chart-head"><div><h2>Planning du jour</h2><span class="muted small">Qui est connecté, et quand.</span></div></div>
    <div class="sd-axis" aria-hidden="true">
        @for ($m = $from; $m <= $to; $m += $step)
            <span style="left:{{ ($m - $from) / $span * 100 }}%">{{ $hour($m) }}</span>
        @endfor
    </div>
    <div class="sd-rows">
        @foreach ($people as $p)
            @php $left = ($minutes($p['starts_at']) - $from) / $span * 100; $width = max(4, ($minutes($p['ends_at']) - $minutes($p['starts_at'])) / $span * 100); @endphp
            <div class="sd-row">
                <div class="sd-who">{{ $p['name'] }}</div>
                <div class="sd-track">
                    @for ($m = $from + $step; $m < $to; $m += $step)<i style="left:{{ ($m - $from) / $span * 100 }}%"></i>@endfor
                    <span class="sd-bar" style="left:{{ $left }}%;width:{{ $width }}%" title="{{ $p['name'] }} : {{ $p['starts_at'] }} – {{ $p['ends_at'] }}">{{ $p['starts_at'] }} – {{ $p['ends_at'] }}</span>
                </div>
            </div>
        @endforeach
    </div>
</section>

<div class="section-title"><h2>{{ $requests->count() > 1 ? 'Les demandes' : 'La demande' }}</h2></div>
<div class="sd-requests">
    @foreach ($requests as $r)
        <article class="card sd-card {{ $r->status === 'sent' ? 'is-sent' : '' }}">
            <header>
                <div class="row" style="flex-wrap:nowrap">@include('partials.avatar', ['user' => $r->user])
                    <div><strong>{{ $r->isOwnedBy($me) ? 'Ma demande' : $r->user->name }}</strong>
                        <div class="muted small">{{ $r->section?->name ?? $r->service->name }} · déposée le {{ $r->created_at->format('d/m à H:i') }}</div></div>
                </div>
                <span class="badge {{ $labels[$r->status][1] ?? 'b-neutral' }}">{{ $labels[$r->status][0] ?? $r->status }}</span>
            </header>

            <blockquote class="sd-reason"><span>Motif</span>{{ $r->reason }}</blockquote>

            <ul class="sd-people">
                @foreach ($r->people() as $p)
                    <li>
                        <span class="sd-avatar">{{ collect(preg_split('/\s+/', trim($p['name'])))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') }}</span>
                        <div class="sd-name"><strong>{{ $p['name'] }}</strong><span class="muted small">{{ $p['username'] }}</span></div>
                        <span class="sd-time">{{ $p['starts_at'] }} – {{ $p['ends_at'] }}</span>
                    </li>
                @endforeach
            </ul>

            @if ($r->status === 'sent')
                <footer class="muted small">@include('partials.icon', ['name' => 'check']) Transmise à {{ $team }} par courriel le {{ $r->mailed_at?->format('d/m/Y à H:i') }}</footer>
            @elseif ($r->isOwnedBy($me) && $r->isPending())
                <footer>
                    <span class="muted small">Elle peut être retirée jusqu'à l'envoi.</span>
                    <form method="post" action="{{ route('sessions.cancel', $r) }}" data-confirm="Retirer cette demande ?">@csrf @method('DELETE')<button class="btn btn-sm btn-danger">Retirer ma demande</button></form>
                </footer>
            @endif
        </article>
    @endforeach
</div>
@endsection
