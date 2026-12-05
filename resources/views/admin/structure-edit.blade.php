@extends('layouts.app')
@section('title', 'Modifier')

@section('content')
<div class="hero"><div><div class="eyebrow">{{ $config['title'] }}</div><h1>{{ $item->name }}</h1></div></div>
<form method="post" action="{{ route('admin.structure.update', [$kind, $item->id]) }}" class="card stack" style="max-width:560px">
    @csrf @method('PUT')
    @include('admin.structure-fields')
    <div class="row"><button class="btn btn-primary">Enregistrer</button><a class="btn" href="{{ route('admin.structure.index', $kind) }}">Retour</a></div>
</form>
@endsection
