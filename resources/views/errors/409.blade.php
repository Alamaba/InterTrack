@extends('errors.layout')
@section('code', '409')
@section('heading', 'La situation a changé')
{{-- Les messages 409 sont écrits par l'application et destinés à l'utilisateur. --}}
@section('message', $exception->getMessage() ?: 'Cette action n\'est plus possible. Actualisez la page.')
