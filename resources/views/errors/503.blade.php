@extends('errors.layout')
@section('code', '503')
@section('heading', 'Maintenance en cours')
@section('message', 'L\'application revient dans quelques instants.')
@section('actions')
    <button type="button" class="btn btn-primary btn-lg" onclick="location.reload()">Réessayer</button>
@endsection
