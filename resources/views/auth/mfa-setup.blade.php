@extends('layouts.app')
@section('title', 'Double authentification')

@section('content')
<div class="hero"><div><div class="eyebrow">Sécurité</div><h1>Reliez votre <span>téléphone</span></h1><p>Deux minutes suffisent.</p></div></div>

<div class="setup">
    <figure class="qr">
        <div class="qr-frame"><img src="{{ $qr }}" alt="QR code à scanner avec votre application" width="280" height="280"><i></i></div>
        <figcaption>Scannez avec votre application</figcaption>
        <div class="chips" style="justify-content:center"><span class="badge b-neutral">Google Authenticator</span><span class="badge b-neutral">Microsoft Authenticator</span><span class="badge b-neutral">Autre application TOTP</span></div>
    </figure>

    <div class="card stack">
        <div class="step"><span class="num">1</span><div><strong>Installez une application d'authentification</strong><p class="muted small">Depuis Google Play ou l'App Store.</p></div></div>
        <div class="step"><span class="num">2</span><div><strong>Ajoutez un compte et scannez le QR code</strong>
            <details class="filters" style="margin-top:6px"><summary class="small">Impossible de scanner ? Saisir la clé à la main</summary>
                <p class="key-text">{{ trim(chunk_split($secret, 4, ' ')) }}</p>
                <button type="button" class="btn btn-sm" data-copy="{{ $secret }}">Copier la clé</button>
            </details>
        </div></div>
        <div class="step"><span class="num">3</span><div class="stack grow">
            <strong>Saisissez le code à 6 chiffres affiché</strong>
            <form method="post" action="{{ route('mfa.enable') }}" class="stack">
                @csrf @method('PUT')
                <input name="code" class="otp" required inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" aria-label="Code à 6 chiffres" placeholder="000000">
                <div class="row"><button class="btn btn-primary btn-lg">Activer</button><a class="btn btn-lg" href="{{ route('profile.edit') }}">Annuler</a></div>
            </form>
        </div></div>
    </div>
</div>
@endsection
