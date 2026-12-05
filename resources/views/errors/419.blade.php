@extends('errors.layout')
@section('code', '419')
@section('heading', 'Session expirée')
@section('message', 'La page est restée ouverte trop longtemps. Reconnectez-vous puis recommencez.')
@section('actions')
    <a class="btn btn-primary btn-lg" href="{{ url('/') }}">Se reconnecter</a>
@endsection
