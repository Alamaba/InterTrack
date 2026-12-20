@extends('layouts.base')

@section('body')
@php
    $user = auth()->user();
    $pending = $user->canValidate() ? \App\Models\Departure::pendingFor($user)->count() : 0;
    $calendar = \App\Support\WorkCalendar::get();
    $canLeave = $user->role->canDeclare() && $calendar->isOpen() && ! $user->openDeparture()->exists();
    $leaveDialog = $canLeave && ! request()->routeIs('departures.create');
    $alerts = $user->isAdmin() ? 0 : $user->unreadNotifications()->count();

    if ($user->isAdmin()) {
        $links = [
            ['Accueil', route('admin.overview'), 'grid', request()->routeIs('admin.overview'), 0],
            ['Départements', route('admin.structure.index', 'departements'), 'building', request()->route('kind') === 'departements', 0],
            ['Services', route('admin.structure.index', 'services'), 'briefcase', request()->route('kind') === 'services', 0],
            ['Sections', route('admin.structure.index', 'sections'), 'layers', request()->route('kind') === 'sections', 0],
            ['Cellules', route('admin.structure.index', 'cellules'), 'cell', request()->route('kind') === 'cellules', 0],
            ['Comptes', route('admin.users.index'), 'users', request()->routeIs('admin.users.*'), 0],
            ['Horaires', route('admin.schedule.index'), 'clock', request()->routeIs('admin.schedule.*'), 0],
            ['Journal', route('admin.journal'), 'shield', request()->routeIs('admin.journal'), 0],
        ];
    } else {
        $links = [['Présence', route('dashboard'), 'home', request()->routeIs('dashboard'), 0]];
        if ($user->canValidate()) {
            $links[] = ['Validations', route('validations.index'), 'check', request()->routeIs('validations.*'), $pending];
        }
        if ($user->role !== \App\Enums\Role::Agent) {
            $links[] = ['Statistiques', route('statistics'), 'chart', request()->routeIs('statistics'), 0];
        }
        if (in_array($user->role->value, ['chef_departement', 'chef_service', 'chef_section'], true)) {
            $links[] = ['Intérim', route('interim.index'), 'repeat', request()->routeIs('interim.*'), 0];
        }
        $unseenLeaves = $user->canValidate() ? \App\Models\LeaveRequest::receivedBy($user)->whereNull('seen_at')->count() : 0;
        $links[] = ['Congés', route('leaves.index'), 'calendar', request()->routeIs('leaves.*'), $unseenLeaves];
        $pendingSessions = 0;
        $links[] = ['Sessions', route('sessions.index'), 'key', request()->routeIs('sessions.*'), $pendingSessions];
        $links[] = ['Historique', route('departures.index'), 'clock', request()->routeIs('departures.index'), 0];
    }
@endphp

<header class="topbar">
    <a href="{{ route('dashboard') }}" class="brand"><span class="logo"></span>{{ config('app.name') }}</a>
    <div class="row">
        @unless ($user->isAdmin())
            <a class="iconbtn bell" href="{{ route('notifications.index') }}" aria-label="Notifications">@include('partials.icon', ['name' => 'bell'])<span class="count" data-alert-count @if (! $alerts) hidden @endif>{{ $alerts }}</span></a>
        @endunless
        @include('partials.theme-toggle', ['compact' => true])
        <a class="iconbtn" href="{{ route('profile.edit') }}" aria-label="Mon compte et sécurité">@include('partials.icon', ['name' => 'key'])</a>
        <form method="post" action="{{ route('logout') }}">@csrf<input type="hidden" name="push_endpoint" data-push-endpoint><button class="iconbtn" aria-label="Se déconnecter">@include('partials.icon', ['name' => 'logout'])</button></form>
    </div>
</header>

<div class="shell" data-hours="{{ $calendar->encoded() }}">
    <aside class="side">
        <a href="{{ route('dashboard') }}" class="brand"><span class="logo"></span>{{ config('app.name') }}</a>

        @if ($canLeave)
            <a class="btn btn-primary btn-lg" href="{{ route('departures.create') }}" @if ($leaveDialog) data-open="leave" @endif>@include('partials.icon', ['name' => 'send']) Je pars</a>
        @endif

        <nav class="nav">
            @foreach ($links as [$label, $url, $icon, $active, $count])
                <a href="{{ $url }}" @class(['active' => $active])>@include('partials.icon', ['name' => $icon]) {{ $label }} @if ($count)<span class="count">{{ $count }}</span>@endif</a>
            @endforeach
            @unless ($user->isAdmin())
                <a href="{{ route('notifications.index') }}" @class(['active' => request()->routeIs('notifications.*')])>@include('partials.icon', ['name' => 'bell']) Notifications <span class="count" data-alert-count @if (! $alerts) hidden @endif>{{ $alerts }}</span></a>
            @endunless
        </nav>

        @include('partials.theme-toggle')

        <div class="me">
            @include('partials.avatar', ['class' => 'light'])
            <div class="grow"><strong>{{ $user->name }}</strong><span class="role">{{ $user->role->label() }}</span></div>
            <a class="iconbtn" href="{{ route('profile.edit') }}" title="Mon compte et sécurité" aria-label="Mon compte et sécurité">@include('partials.icon', ['name' => 'key'])</a>
            <form method="post" action="{{ route('logout') }}">@csrf<input type="hidden" name="push_endpoint" data-push-endpoint><button class="iconbtn" title="Se déconnecter" aria-label="Se déconnecter">@include('partials.icon', ['name' => 'logout'])</button></form>
        </div>
    </aside>

    <main class="main">
        @if (config('access.relax'))<div class="notice ko" role="alert" style="margin-bottom:18px"><strong>Mode essai actif</strong> (ACCESS_RELAX) : les horaires de travail et l'heure limite des sessions sont ignorés. À retirer du <code>.env</code> avant la production.</div>@endif
        @if ($errors->any() && old('_form') !== 'departure')<div class="notice ko" role="alert" style="margin-bottom:18px">{{ $errors->first() }}</div>@endif
        @yield('content')
    </main>
</div>

<nav class="tabbar">
    @foreach ($links as [$label, $url, $icon, $active, $count])
        <a href="{{ $url }}" @class(['active' => $active])>@include('partials.icon', ['name' => $icon]) {{ $label }} @if ($count)<span class="count">{{ $count }}</span>@endif</a>
    @endforeach
    @if ($canLeave)
        <a class="go" href="{{ route('departures.create') }}" @if ($leaveDialog) data-open="leave" @endif>@include('partials.icon', ['name' => 'send']) Je pars</a>
    @endif
</nav>

@foreach (['success' => 'ok', 'error' => 'ko'] as $key => $tone)
    @if (session($key))
        <div class="toast {{ $tone }}" role="status">
            <span class="mark">@include('partials.icon', ['name' => $tone === 'ok' ? 'check' : 'close'])</span>
            <span>{{ session($key) }}@if ($key === 'success' && session('authorization')) <a class="toast-link" href="{{ session('authorization') }}">{{ session('authorization_label', 'Télécharger la fiche d\'autorisation') }}</a>@endif</span>
            <button type="button" class="iconbtn" data-close aria-label="Fermer">@include('partials.icon', ['name' => 'close'])</button>
        </div>
    @endif
@endforeach

@if ($leaveDialog)
    <dialog id="leave" @if (old('_form') === 'departure' && $errors->any()) data-autoopen @endif>
        <div class="dialog-head">
            <div><div class="eyebrow">Nouveau départ</div><h2>Vous partez ?</h2></div>
            <button type="button" class="iconbtn" data-close aria-label="Fermer">@include('partials.icon', ['name' => 'close'])</button>
        </div>
        <div class="dialog-body">@include('partials.departure-form')</div>
    </dialog>
@endif

@unless ($user->isAdmin())
    <div data-poll="{{ route('notifications.poll') }}" data-user="{{ $user->id }}" data-page="{{ route('notifications.index') }}" hidden></div>
@endunless

@if (! $user->isAdmin() && \App\Support\Push::configured())
    <div data-push="{{ route('push.store') }}" data-test="{{ route('push.test') }}" data-key="{{ config('webpush.vapid.public_key') }}" data-user="{{ $user->id }}" data-csrf="{{ csrf_token() }}" hidden></div>
@endif

@if (session('fx'))
    <div class="fx {{ session('fx') }}" aria-hidden="true"><div>@include('partials.icon', ['name' => session('fx') === 'return' ? 'home' : 'check'])</div></div>
@endif

<dialog id="confirm" class="confirm">
    <div class="stack">
        <h2>Confirmer</h2>
        <p data-message></p>
        <div class="row" style="justify-content:flex-end">
            <button type="button" class="btn" data-close>Non, revenir</button>
            <button type="button" class="btn btn-dark" data-yes>Oui, confirmer</button>
        </div>
    </div>
</dialog>
@endsection
