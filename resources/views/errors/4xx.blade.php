@extends('errors.layout')
@section('code', (string) $exception->getStatusCode())
@section('heading', "Demande impossible")
@section('message', "Cette demande n'a pas pu être traitée.")
