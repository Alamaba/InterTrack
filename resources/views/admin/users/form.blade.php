@extends('layouts.app')
@section('title', $user->exists ? 'Modifier un compte' : 'Nouveau compte')

@section('content')
@php
    $help = [
        'admin' => 'Gère la structure et les comptes.',
        'chef_departement' => 'Voit tous les services.',
        'chef_service' => 'Voit et valide son service.',
        'chef_section' => 'Se signale et valide sa section.',
        'agent' => 'Signale ses départs.',
    ];
@endphp
<div class="hero"><div><div class="eyebrow">Comptes</div><h1>{{ $user->exists ? $user->name : 'Nouveau compte' }}</h1></div></div>

<form method="post" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="stack" style="max-width:880px" data-account-form>
    @csrf
    @if ($user->exists) @method('PUT') @endif

    <div class="card step"><span class="num">1</span><div class="stack">
        <h2>Identité</h2>
        <div class="form-grid">
            <div class="field"><label for="name">Nom complet</label><input id="name" name="name" value="{{ old('name', $user->name) }}" required></div>
            <div class="field"><label for="phone">Téléphone (facultatif)</label><input id="phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}"></div>
        </div>
    </div></div>

    <div class="card step"><span class="num">2</span><div class="stack">
        <h2>Rôle et affectation</h2>
        <div class="choices roles">
            @foreach (\App\Enums\Role::cases() as $role)
                <label class="choice"><input type="radio" name="role" value="{{ $role->value }}" @checked(old('role', $user->role?->value) === $role->value) required><div><strong>{{ $role->label() }}</strong><span class="muted small">{{ $help[$role->value] }}</span></div></label>
            @endforeach
        </div>
        <div class="field" data-roles="chef_departement"><label for="department_id">Département</label>
            <select id="department_id" name="department_id"><option value="">Choisir…</option>
                @foreach ($departments as $department)<option value="{{ $department->id }}" @selected((int) old('department_id', $user->department_id) === $department->id)>{{ $department->name }}</option>@endforeach
            </select>
        </div>
        <div class="field" data-roles="chef_service"><label for="service_id">Service</label>
            <select id="service_id" name="service_id"><option value="">Choisir…</option>
                @foreach ($services as $service)<option value="{{ $service->id }}" @selected((int) old('service_id', $user->service_id) === $service->id)>{{ $service->name }} ({{ $service->department->name }})</option>@endforeach
            </select>
        </div>
        <div class="field" data-roles="chef_section,agent"><label for="section_id">Section</label>
            <select id="section_id" name="section_id"><option value="">Choisir…</option>
                @foreach ($sections as $section)<option value="{{ $section->id }}" @selected((int) old('section_id', $user->section_id) === $section->id)>{{ $section->name }} ({{ $section->service->name }})</option>@endforeach
            </select>
        </div>
    </div></div>

    <div class="card step"><span class="num">3</span><div class="stack">
        <h2>Accès</h2>
        <div class="form-grid">
            <div class="field"><label for="username">Identifiant de connexion</label><input id="username" name="username" value="{{ old('username', $user->username) }}" required autocomplete="off"></div>
            <div class="field"><label for="password">{{ $user->exists ? 'Nouveau mot de passe (vide = inchangé)' : 'Mot de passe (8 caractères minimum)' }}</label>
                <div class="password"><input id="password" type="password" name="password" minlength="8" autocomplete="new-password" @required(! $user->exists)><button type="button" data-reveal>Afficher</button></div>
            </div>
        </div>
        <label class="switch"><input type="checkbox" name="is_active" value="1" @checked($errors->any() ? old('is_active') : $user->is_active)> Compte actif</label>
    </div></div>

    <div class="row"><button class="btn btn-primary btn-lg">Enregistrer</button><a class="btn btn-lg" href="{{ route('admin.users.index') }}">Retour</a></div>
</form>
@endsection
