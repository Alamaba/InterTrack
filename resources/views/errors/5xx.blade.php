@extends('errors.layout')
@section('code', (string) $exception->getStatusCode())
@section('heading', "Un problème est survenu")
@section('message', "L'application a rencontré une erreur. Réessayez dans quelques instants.")
