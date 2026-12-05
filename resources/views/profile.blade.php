@extends('layouts.app')
@section('title', 'Mot de passe')

@section('content')
@php $me = auth()->user(); @endphp
<div class="hero"><div><div class="eyebrow">Mon compte</div><h1>{{ $me->name }}</h1><p>{{ $me->role->label() }} · {{ $me->affectation() }} · identifiant « {{ $me->username }} »</p></div></div>
<div class="card row" style="max-width:520px;margin-bottom:18px;flex-wrap:nowrap;align-items:flex-start">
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

<form method="post" action="{{ route('profile.update') }}" class="card stack" style="max-width:520px">
    @csrf @method('PUT')
    <h2>Changer le mot de passe</h2>
    @foreach (['current_password' => ['Mot de passe actuel', 'current-password'], 'password' => ['Nouveau mot de passe (8 caractères minimum)', 'new-password'], 'password_confirmation' => ['Confirmation', 'new-password']] as $name => [$label, $auto])
        <div class="field">
            <label for="{{ $name }}">{{ $label }}</label>
            <div class="password"><input id="{{ $name }}" type="password" name="{{ $name }}" required autocomplete="{{ $auto }}"><button type="button" data-reveal>Afficher</button></div>
        </div>
    @endforeach
    <button class="btn btn-primary btn-lg">Enregistrer</button>
</form>
@endsection
