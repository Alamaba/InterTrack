@extends('layouts.app')
@section('title', 'Journal')

@section('content')
<div class="hero"><div><div class="eyebrow">Sécurité</div><h1>Le <span>journal</span></h1><p>Connexions et actions sensibles, conservées un an.</p></div></div>

<form method="get" class="card form-grid" style="margin-bottom:18px">
    <div class="field"><label for="q">Identifiant ou détail</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}"></div>
    <div class="field"><label for="action">Action</label>
        <select id="action" name="action"><option value="">Toutes</option>
            @foreach (\App\Support\Audit::ACTIONS as $key => $label)<option value="{{ $key }}" @selected(($filters['action'] ?? '') === $key)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div class="row" style="align-self:end"><button class="btn btn-dark">Filtrer</button><a class="btn" href="{{ route('admin.journal') }}">Effacer</a></div>
</form>

@if ($entries->isEmpty())
    <div class="empty"><span class="ring"></span><strong>Aucune entrée</strong></div>
@else
    <div class="card scroll-x">
        <table class="data-table journal">
            <thead><tr><th>Date</th><th>Compte</th><th>Action</th><th>Détail</th><th>Adresse IP</th></tr></thead>
            <tbody>
            @foreach ($entries as $entry)
                <tr>
                    <td>{{ $entry->created_at->format('d/m/Y H:i:s') }}</td>
                    <td><strong>{{ $entry->actor }}</strong></td>
                    <td><span class="badge {{ in_array($entry->action, ['login_failed', 'mfa_failed']) ? 'b-refuse' : (str_starts_with($entry->action, 'mfa') ? 'b-personnel' : 'b-neutral') }}">{{ \App\Support\Audit::ACTIONS[$entry->action] ?? $entry->action }}</span></td>
                    <td>{{ $entry->details }}</td>
                    <td class="muted">{{ $entry->ip }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $entries])
@endif
@endsection
