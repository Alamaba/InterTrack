@extends('layouts.app')
@section('title', 'Comptes')

@section('content')
<div class="hero">
    <div><div class="eyebrow">Administration</div><h1>Les <span>comptes</span></h1><p>{{ $users->total() }} compte{{ $users->total() > 1 ? 's' : '' }}</p></div>
    <a class="btn btn-primary btn-lg hero-action" href="{{ route('admin.users.create') }}">@include('partials.icon', ['name' => 'plus']) Nouveau compte</a>
</div>

<div class="segmented" style="margin-bottom:14px">
    <a href="{{ route('admin.users.index', array_filter(['q' => request('q')])) }}" @class(['active' => ! request('role')])>Tous</a>
    @foreach (\App\Enums\Role::cases() as $role)
        <a href="{{ route('admin.users.index', array_filter(['q' => request('q'), 'role' => $role->value])) }}" @class(['active' => request('role') === $role->value])>{{ $role->label() }}</a>
    @endforeach
</div>

<form method="get" class="row" style="margin-bottom:18px">
    @if (request('role'))<input type="hidden" name="role" value="{{ request('role') }}">@endif
    <div class="search grow">@include('partials.icon', ['name' => 'search'])<input type="search" name="q" value="{{ request('q') }}" placeholder="Nom ou identifiant, puis Entrée" aria-label="Chercher un compte"></div>
    <button class="btn btn-dark">Chercher</button>
</form>

@if ($users->isEmpty())
    <div class="empty"><span class="ring"></span><strong>Aucun compte trouvé</strong></div>
@else
    <div class="card list">
        @foreach ($users as $user)
            <div class="item">
                <div class="row" style="flex-wrap:nowrap">@include('partials.avatar', ['user' => $user])<div><strong>{{ $user->name }}</strong><div class="muted small">{{ $user->username }}</div></div></div>
                <div class="wide">{{ $user->role->label() }}</div>
                <div class="wide">{{ $user->affectation() }}@if ($user->section)<div class="muted small">{{ $user->service?->name }}</div>@endif</div>
                <div><span class="badge {{ $user->is_active ? 'b-present' : 'b-annule' }}">{{ $user->is_active ? 'Actif' : 'Désactivé' }}</span>@if ($user->hasMfa()) <span class="badge b-personnel" title="Double authentification">MFA</span>@endif</div>
                <a class="btn btn-sm" href="{{ route('admin.users.edit', $user) }}">Modifier</a>
            </div>
        @endforeach
    </div>
@endif
@include('partials.pager', ['paginator' => $users])
@endsection
