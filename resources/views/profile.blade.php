@extends('layouts.app')
@section('title', 'Mot de passe')

@section('content')
@php
    $me = auth()->user();
    $external = $me->usesDirectory();
    $secret = $external ? 'Mot de passe Windows' : 'Mot de passe';
@endphp
<div class="hero"><div><div class="eyebrow">Mon compte et sécurité</div><h1>{{ $me->name }}</h1><p>{{ $me->job_title ?: $me->role->label() }} · {{ $me->affectation() }} · identifiant « {{ $me->username }} »</p></div></div>
<div class="card row" style="max-width:640px;margin-bottom:18px;flex-wrap:nowrap;align-items:flex-start">
    @include('partials.avatar', ['user' => $me, 'class' => 'huge'])
    <div class="stack grow" style="gap:10px">
        <h2>Photo de profil</h2>
        <form method="post" action="{{ route('photos.store') }}" enctype="multipart/form-data">
            @csrf
            <label class="btn">@include('partials.icon', ['name' => 'camera']) Choisir une photo<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-photo hidden></label>
        </form>
        <span class="muted small">JPG, PNG ou WebP, 2 Mo maximum. Visible par votre département.</span>
        @if ($me->photo_path)<form method="post" action="{{ route('photos.destroy') }}" data-confirm="Retirer votre photo ?">@csrf @method('DELETE')<button class="btn btn-sm btn-danger">Retirer la photo</button></form>@endif
    </div>
</div>

@if ($me->role->value !== 'admin')
<section class="card stack" id="signature" style="max-width:640px;margin-bottom:18px">
    <div class="row between"><h2>Ma signature</h2><span class="badge {{ $me->signature ? 'b-present' : 'b-neutral' }}">{{ $me->signature ? 'Enregistrée' : 'Aucune' }}</span></div>
    <p class="muted">Enregistrée une fois, elle est proposée automatiquement quand vous signez une fiche d'autorisation : plus besoin de la redessiner.</p>
    @if ($me->signature)<div class="sig-preview"><img src="{{ $me->signature }}" alt="Votre signature"></div>@endif
    @error('image')<div class="error">{{ $message }}</div>@enderror
    @error('drawing')<div class="error">{{ $message }}</div>@enderror
    <div class="row" style="flex-wrap:wrap">
        <form method="post" action="{{ route('signature.store') }}" enctype="multipart/form-data">
            @csrf
            <label class="btn">@include('partials.icon', ['name' => 'download']) Importer une image<input type="file" name="image" accept="image/png,image/jpeg" data-auto-submit hidden></label>
        </form>
        <button type="button" class="btn btn-dark" data-open="profile-signature">@include('partials.icon', ['name' => 'pen']) {{ $me->signature ? 'Dessiner à nouveau' : 'Dessiner ma signature' }}</button>
        @if ($me->signature)<form method="post" action="{{ route('signature.destroy') }}" data-confirm="Supprimer votre signature enregistrée ?">@csrf @method('DELETE')<button class="btn btn-danger">Supprimer</button></form>@endif
    </div>
    <span class="muted small">Image : PNG ou JPG, 2 Mo maximum, signature à l'encre sur fond clair : le fond blanc est retiré automatiquement.</span>
    <form method="post" action="{{ route('signature.store') }}" data-profile-signature hidden>@csrf<input type="hidden" name="drawing"></form>
</section>

<dialog id="profile-signature" class="signature-dialog">
    <div class="dialog-head">
        <div><div class="eyebrow">Signature</div><h2>Dessinez votre signature</h2></div>
        <button type="button" class="iconbtn" data-close aria-label="Fermer">@include('partials.icon', ['name' => 'close'])</button>
    </div>
    <div class="dialog-body stack">
        <canvas width="600" height="240" data-signature-pad aria-label="Zone de signature"></canvas>
        <p class="muted small">Dessinez avec la souris, le doigt ou un stylet.</p>
        <div class="row"><button type="button" class="btn btn-primary" data-profile-ok>Enregistrer</button><button type="button" class="btn" data-profile-erase>Effacer</button></div>
    </div>
</dialog>
@endif

@if (session('recovery'))
    <section class="card stack recovery" style="max-width:640px;margin-bottom:18px">
        <div><div class="eyebrow">À conserver maintenant</div><h2>Vos codes de secours</h2></div>
        <p class="muted">Chaque code remplace une fois celui de l'application si vous n'avez plus votre téléphone. <strong>Ils ne seront plus jamais affichés.</strong></p>
        <ol class="codes">@foreach (session('recovery') as $code)<li>{{ $code }}</li>@endforeach</ol>
        <div class="row"><button type="button" class="btn btn-dark" data-copy="{{ implode("\n", session('recovery')) }}">Copier les codes</button></div>
    </section>
@endif

<section class="card stack" style="max-width:640px;margin-bottom:18px">
    <div class="row between">
        <h2>Double authentification</h2>
        <span class="badge {{ $me->hasMfa() ? 'b-present' : 'b-neutral' }}">{{ $me->hasMfa() ? 'Activée' : 'Désactivée' }}</span>
    </div>
    @if (! $me->hasMfa())
        <p class="muted">En plus du mot de passe, un code à 6 chiffres de Google Authenticator, Microsoft Authenticator ou d'une autre application sera demandé à la connexion.</p>
        <form method="post" action="{{ route('mfa.start') }}" class="stack">
            @csrf
            @include('partials.password-field', ['name' => 'current_password', 'label' => 'Confirmez votre '.mb_strtolower(mb_substr($secret, 0, 1)).mb_substr($secret, 1), 'auto' => 'current-password', 'id' => 'mfa-pass'])
            <div><button class="btn btn-primary">@include('partials.icon', ['name' => 'shield']) Configurer</button></div>
        </form>
    @else
        <p class="muted">Activée le {{ $me->mfa_enabled_at->format('d/m/Y') }}. Codes de secours restants : <strong>{{ count($me->mfa_recovery_codes ?? []) }}</strong>.</p>
        <details class="filters">
            <summary>@include('partials.icon', ['name' => 'repeat']) Générer de nouveaux codes de secours</summary>
            <form method="post" action="{{ route('mfa.codes') }}" class="stack">
                @csrf
                @include('partials.password-field', ['name' => 'current_password', 'label' => $secret, 'auto' => 'current-password', 'id' => 'codes-pass'])
                <div><button class="btn btn-dark">Générer</button></div>
            </form>
        </details>
        <details class="filters">
            <summary>@include('partials.icon', ['name' => 'close']) Désactiver</summary>
            <form method="post" action="{{ route('mfa.disable') }}" class="stack" data-confirm="Désactiver la double authentification ?">
                @csrf @method('DELETE')
                @include('partials.password-field', ['name' => 'current_password', 'label' => $secret, 'auto' => 'current-password', 'id' => 'off-pass'])
                <div class="field"><label for="off-code">Code de l'application ou code de secours</label><input id="off-code" name="code" required maxlength="20" autocomplete="one-time-code"></div>
                <div><button class="btn btn-danger">Désactiver</button></div>
            </form>
        </details>
    @endif
</section>

@if ($external)
    <section class="card stack" style="max-width:640px">
        <h2>Mot de passe</h2>
        <p class="muted">Vous vous connectez avec votre compte Windows : le mot de passe se change sur votre ordinateur, pas dans InterTrack.</p>
    </section>
@else
    <form method="post" action="{{ route('password.update') }}" class="card stack" style="max-width:640px">
        @csrf @method('PUT')
        <h2>Changer le mot de passe</h2>
        @include('partials.password-form')
        <button class="btn btn-primary btn-lg">Enregistrer</button>
    </form>
@endif
@endsection
