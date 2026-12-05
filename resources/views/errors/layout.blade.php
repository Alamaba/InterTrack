{{-- Autonome : doit s'afficher même si la base de données ou la session est en panne. --}}
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('code') · {{ config('app.name') }}</title>
    <script>
        (function () {
            var saved = null;
            try { saved = localStorage.getItem('theme'); } catch (e) {}
            document.documentElement.dataset.theme = saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        })();
    </script>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=errors">
</head>
<body>
    <main class="oops">
        <div class="brand"><span class="logo"></span>{{ config('app.name') }}</div>
        <div class="oops-body">
            <p class="oops-code" aria-hidden="true">@php($digits = str_split(trim($__env->yieldContent('code'))))@foreach ($digits as $digit)@if ($digit === '0')<span class="oops-ring"></span>@else<span>{{ $digit }}</span>@endif @endforeach</p>
            <div class="eyebrow">Erreur @yield('code')</div>
            <h1>@yield('heading')</h1>
            <p class="oops-text">@yield('message')</p>
            <div class="oops-actions">
                @hasSection('actions')
                    @yield('actions')
                @else
                    <a class="btn btn-primary btn-lg" href="{{ url('/') }}">Retour à l'accueil</a>
                    <button type="button" class="btn btn-ghost btn-lg" onclick="history.back()">Page précédente</button>
                @endif
            </div>
        </div>
        <p class="oops-foot">Le problème persiste ? Contactez votre service informatique.</p>
    </main>
</body>
</html>
