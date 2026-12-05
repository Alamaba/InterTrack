@extends('layouts.base')

@section('body')
<div class="login">
    <div class="art">
        <div class="brand"><span class="logo"></span>{{ config('app.name') }}</div>
        <div><h1>@yield('slogan')</h1></div>
        <p>@yield('explain')</p>
    </div>
    <div class="panel">
        @include('partials.theme-toggle', ['compact' => true])
        <div class="stack" style="width:min(400px,100%)">
            @if (session('error'))<div class="notice ko" role="alert">{{ session('error') }}</div>@endif
            @if ($errors->any())<div class="notice ko" role="alert">{{ $errors->first() }}</div>@endif
            @yield('content')
        </div>
    </div>
</div>
@endsection
