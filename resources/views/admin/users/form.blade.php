@extends('layouts.app')
@section('title', $user->exists ? 'Modifier un compte' : 'Nouveau compte')

@section('content')
@php
    $help = [
        'admin' => 'Gère la structure et les comptes.',
        'chef_departement' => 'Voit tout le département.',
        'chef_service' => 'Voit et valide son service.',
        'chef_section' => 'Se signale et valide sa section.',
        'responsable' => 'Se signale et valide sa cellule.',
        'agent' => 'Signale ses départs.',
    ];
    $directory = \App\Support\Directory::enabled();
    $others = 'chef_departement,chef_service,chef_section,responsable,agent';
    $needsPassword = ! $user->exists || $user->usesDirectory();
    $viaDirectory = (bool) old('directory_login', $user->exists ? ($user->directory_login !== false) : true);
@endphp
<div class="hero"><div><div class="eyebrow">Comptes</div><h1>{{ $user->exists ? $user->name : 'Nouveau compte' }}</h1></div></div>

<form method="post" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="stack" style="max-width:880px" data-account-form>
    @csrf
    @if ($user->exists) @method('PUT') @endif

    <div class="card step"><span class="num">1</span><div class="stack">
        <h2>Identité</h2>
        @if ($directory)
            <div class="field" data-directory="{{ route('admin.directory') }}">
                <label for="lookup">Chercher dans l'annuaire</label>
                <input id="lookup" type="search" placeholder="Nom ou identifiant, 2 lettres minimum" autocomplete="off">
                <div class="dir-results" hidden></div>
                <span class="muted small" role="status">Choisissez la personne : son nom et son identifiant se remplissent.</span>
            </div>
        @endif
        <div class="form-grid">
            <div class="field"><label for="name">Nom complet</label><input id="name" name="name" value="{{ old('name', $user->name) }}" required></div>
            <div class="field"><label for="job_title">Titre ou fonction (facultatif)</label><input id="job_title" name="job_title" value="{{ old('job_title', $user->job_title) }}" maxlength="100" list="titles" placeholder="Ex. : Admin DB, Ingénieur Innovation et IA" autocomplete="off">
                <datalist id="titles">@foreach ($titles as $title)<option value="{{ $title }}">@endforeach</datalist>
                <span class="muted small">Imprimé sur la fiche d'autorisation d'absence, à la ligne « en qualité de ».</span></div>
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
        <div class="field" data-roles="chef_section"><label for="section_id">Section</label>
            <select id="section_id" name="section_id"><option value="">Choisir…</option>
                @foreach ($sections as $section)<option value="{{ $section->id }}" @selected((int) old('section_id', $user->section_id) === $section->id)>{{ $section->name }} ({{ $section->service->name }})</option>@endforeach
            </select>
        </div>
        <div class="field" data-roles="responsable"><label for="cell_id">Cellule</label>
            <select id="cell_id" name="cell_id"><option value="">Choisir…</option>
                @foreach ($cells as $cell)<option value="{{ $cell->id }}" @selected((int) old('cell_id', $user->service_id) === $cell->id)>{{ $cell->name }} ({{ $cell->department->name }})</option>@endforeach
            </select>
            @if ($cells->isEmpty())<span class="muted small">Aucune cellule : créez-en une dans le menu « Cellules ».</span>@endif
        </div>
        @php $unit = old('unit', $user->section_id ? 'section:'.$user->section_id : ($user->service_id ? 'cell:'.$user->service_id : '')); @endphp
        <div class="field" data-roles="agent"><label for="unit">{{ $cells->isEmpty() ? 'Section' : 'Section ou cellule' }}</label>
            <select id="unit" name="unit"><option value="">Choisir…</option>
                @foreach ($sections as $section)<option value="section:{{ $section->id }}" @selected($unit === 'section:'.$section->id)>{{ $section->name }} ({{ $section->service->name }})</option>@endforeach
                @foreach ($cells as $cell)<option value="cell:{{ $cell->id }}" @selected($unit === 'cell:'.$cell->id)>{{ $cell->name }} (Cellule · {{ $cell->department->name }})</option>@endforeach
            </select>
        </div>
    </div></div>

    <div class="card step"><span class="num">3</span><div class="stack">
        <h2>Accès</h2>
        @if ($directory)
            <div class="choices" data-roles="{{ $others }}">
                <label class="choice"><input type="radio" name="directory_login" value="1" @checked($viaDirectory)><div><strong>Compte de l'annuaire (Windows)</strong><span class="muted small">Se connecte avec son identifiant et son mot de passe Windows.</span></div></label>
                <label class="choice"><input type="radio" name="directory_login" value="0" @checked(! $viaDirectory)><div><strong>Mot de passe InterTrack</strong><span class="muted small">Pour une personne absente de l'annuaire : un mot de passe est créé ici.</span></div></label>
            </div>
        @endif
        <div class="form-grid">
            <div class="field"><label for="username">Identifiant de connexion</label><input id="username" name="username" value="{{ old('username', $user->username) }}" required autocomplete="off"></div>
            <div class="field" @if ($directory) data-when="local" @endif><label for="password">{{ $needsPassword ? 'Mot de passe provisoire' : 'Nouveau mot de passe (vide = inchangé)' }}</label>
                <div class="password"><input id="password" type="password" name="password" minlength="10" autocomplete="new-password" @required($needsPassword) @if ($needsPassword) data-required @endif><button type="button" data-reveal>Afficher</button></div>
                <div class="row">
                    <button type="button" class="btn btn-sm" data-generate="password">@include('partials.icon', ['name' => 'repeat']) <span>Générer</span></button>
                    <button type="button" class="btn btn-sm" data-copy-from="password" hidden>Copier</button>
                </div>
                <span class="muted small" data-generated role="status" hidden>Notez-le ou copiez-le avant d'enregistrer : il ne sera plus affiché.</span>
            </div>
        </div>
        <span class="muted small" @if ($directory) data-when="local" @endif>{{ \App\Support\StrongPassword::HINT }} L'utilisateur devra le remplacer à sa prochaine connexion.</span>
        @if ($directory)<span class="muted small" data-when="directory">Pas de mot de passe à créer : la personne se connecte avec son compte Windows. L'identifiant doit être le même que sous Windows.</span>@endif
        <label class="switch"><input type="checkbox" name="is_active" value="1" @checked($errors->any() ? old('is_active') : $user->is_active)> Compte actif</label>
    </div></div>

    <div class="row"><button class="btn btn-primary btn-lg">Enregistrer</button><a class="btn btn-lg" href="{{ route('admin.users.index') }}">Retour</a></div>
</form>

@if ($user->exists)
    <section class="card row between" style="max-width:880px;margin-top:18px">
        <div class="grow">
            <h2>Double authentification</h2>
            <p class="muted small">{{ $user->hasMfa() ? 'Activée le '.$user->mfa_enabled_at->format('d/m/Y').'.' : 'Non configurée. L\'utilisateur l\'active depuis son profil.' }}</p>
        </div>
        @if ($user->hasMfa() && ! $user->is(auth()->user()))
            <form method="post" action="{{ route('admin.users.reset-mfa', $user) }}" data-confirm="Réinitialiser la double authentification de {{ $user->name }} ? Ses sessions seront fermées.">
                @csrf @method('DELETE')
                <button class="btn btn-danger">@include('partials.icon', ['name' => 'repeat']) Réinitialiser le MFA</button>
            </form>
        @else
            <span class="badge {{ $user->hasMfa() ? 'b-present' : 'b-neutral' }}">{{ $user->hasMfa() ? 'Activée' : 'Désactivée' }}</span>
        @endif
    </section>
@endif
@endsection
