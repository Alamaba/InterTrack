@extends('layouts.guest')
@section('title', 'Vérification')
@section('slogan')Une dernière <span>vérification</span>.@endsection
@section('explain', 'Ouvrez votre application d\'authentification et saisissez le code affiché pour InterTrack.')

@section('content')
<form method="post" action="{{ route('mfa.challenge') }}" class="stack" style="width:100%">
    @csrf
    <div><div class="eyebrow">Double authentification</div><h1>Votre code</h1></div>
    <div class="field">
        <label for="code">Code à 6 chiffres ou code de secours</label>
        <input id="code" name="code" class="otp" required autofocus maxlength="20" autocomplete="one-time-code" inputmode="text">
    </div>
    <button class="btn btn-primary btn-lg">Vérifier</button>
    <p class="muted small">Téléphone perdu ? Utilisez un code de secours, ou demandez à l'administrateur de réinitialiser votre double authentification. <a href="{{ route('login') }}"><strong>Retour à la connexion</strong></a></p>
</form>
@endsection
