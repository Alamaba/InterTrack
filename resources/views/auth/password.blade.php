@extends('layouts.guest')
@section('title', 'Nouveau mot de passe')
@section('slogan')Protégez votre <span>compte</span>.@endsection
@section('explain', 'Votre mot de passe actuel est provisoire ou trop faible. Choisissez-en un que vous seul connaissez.')

@section('content')
<form method="post" action="{{ route('password.update') }}" class="stack" style="width:100%">
    @csrf @method('PUT')
    <div><div class="eyebrow">Obligatoire</div><h1>Nouveau mot de passe</h1></div>
    @include('partials.password-form')
    <button class="btn btn-primary btn-lg">Enregistrer et continuer</button>
</form>
<form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-sm">Se déconnecter</button></form>
@endsection
