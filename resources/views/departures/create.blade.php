@extends('layouts.app')
@section('title', 'Signaler un départ')

@section('content')
<div class="hero"><div><div class="eyebrow">Nouveau départ</div><h1>Vous <span>partez</span> ?</h1><p>Trois informations suffisent pour prévenir votre service.</p></div></div>
<div class="card" style="max-width:720px">@include('partials.departure-form')</div>
@endsection
