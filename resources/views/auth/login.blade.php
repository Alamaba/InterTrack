@extends('layouts.base')
@section('title', 'Connexion')

@section('body')
<div class="login">
    <div class="art">
        <div class="brand"><span class="logo"></span>{{ config('app.name') }}</div>
        <div>
            <h1>Qui est parti, <span>où</span> et jusqu'à quand.</h1>
        </div>
        <p>Signalez vos interventions et sorties, et suivez en un coup d'œil la présence de votre service.</p>
    </div>
    <div class="panel">
        @include('partials.theme-toggle', ['compact' => true])
        <form method="post" action="{{ route('login') }}" class="stack">
            @csrf
            <div><div class="eyebrow">Espace personnel</div><h1>Connexion</h1>@if (\App\Support\Directory::enabled())<p class="muted small">Avec votre identifiant et votre mot de passe Windows.</p>@endif</div>
            @if ($errors->any())<div class="notice ko" role="alert">{{ $errors->first() }}</div>@endif
            <div class="field">
                <label for="username">Identifiant</label>
                <input id="username" name="username" value="{{ old('username') }}" required autofocus autocomplete="username">
            </div>
            <div class="field">
                <label for="password">Mot de passe</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <label class="row"><input type="checkbox" name="remember" value="1"> Rester connecté</label>
            <button class="btn btn-primary btn-lg">Se connecter</button>
            <p class="muted small">Pas de compte ? Demandez-le à l'administrateur.</p>
        </form>
    </div>
</div>
@endsection
