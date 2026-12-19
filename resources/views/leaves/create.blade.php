@extends('layouts.app')
@section('title', 'Demande de congé')

@section('content')
@php
    $me = auth()->user();
    $organisation = config('leave.employer') ?: config('app.name');
    $civility = old('civility', $last?->civility ?? 'Mr');
    $error = fn (string $field) => $errors->first($field);
@endphp
<div class="hero">
    <div><div class="eyebrow">Demande de congé</div><h1>Ma <span>demande</span></h1><p>Remplissez la feuille, signez, puis envoyez : vos chefs la reçoivent aussitôt.</p></div>
</div>

<form method="post" action="{{ route('leaves.store') }}" class="paper stack" data-leave data-signer="{{ mb_convert_case(mb_strtolower($me->name), MB_CASE_TITLE) }}"
      data-holidays='@json($holidays)' data-workdays='@json($workdays)' data-today="{{ today()->format('Y-m-d') }}" novalidate>
    @csrf

    <div class="paper-top">{{ config('leave.city') }}, le <span class="paper-date">{{ now()->translatedFormat('d F Y') }}</span></div>
    <h2 class="paper-title">DEMANDE DE CONGÉ</h2>

    <div class="paper-line">
        <div class="paper-civ" role="radiogroup" aria-label="Civilité">
            @foreach (['Mme', 'Mlle', 'Mr'] as $c)
                <label><input type="radio" name="civility" value="{{ $c }}" @checked($civility === $c) required><span>{{ $c }}</span></label>
            @endforeach
        </div>
        <input class="paper-value" value="{{ mb_convert_case(mb_strtolower($me->name), MB_CASE_TITLE) }}" readonly aria-label="Nom et prénom">
    </div>

    <div class="paper-line"><label for="employee">Employé(e)</label><input id="employee" class="paper-value" name="employee" value="{{ old('employee', $employee) }}" maxlength="100"></div>
    <div class="paper-line"><label for="unit">Au service :</label><input id="unit" class="paper-value" name="unit" value="{{ old('unit', $unit) }}" maxlength="150" required></div>

    <div class="paper-line"><span>Demande de</span><output class="paper-value" data-out="working">—</output><span>jours de congé (jours ouvrables)</span></div>

    <div class="paper-line paper-dates">
        <label for="starts_on">Du</label>
        <input id="starts_on" type="date" name="starts_on" data-fr-date data-min="{{ today()->format('Y-m-d') }}" value="{{ old('starts_on') }}" required>
        <label for="ends_on">au</label>
        <input id="ends_on" type="date" name="ends_on" data-fr-date data-min="{{ today()->format('Y-m-d') }}" value="{{ old('ends_on') }}" required>
        <span>inclus</span>
    </div>

    <div class="paper-line"><span>Nombre de jours fériés inclus</span><output class="paper-value" data-out="off">—</output></div>
    <div class="paper-line"><span>Date de reprise de travail</span><output class="paper-value" data-out="resume">—</output></div>
    <p class="muted small" data-leave-note role="status">Choisissez la première et la dernière date : les jours ouvrables (dimanche au jeudi, hors jours fériés) se calculent seuls.</p>

    <div class="paper-sub">Congés exceptionnels :</div>
    <div class="paper-scroll">
    <table class="paper-table">
        <tr>
            <th>Congé de mariage de l'intéressé(e)</th><th>Congé de Paternité</th><th>Congé de mariage de l'enfant</th>
            <th>Congé (suite au Décès)<br>- Conjoint<br>- Enfant<br>- Père<br>- Mère</th>
            <th>Congé (suite au décès)<br>- Belle-mère<br>- Beau-père<br>- Frère<br>- Sœur</th>
        </tr>
        <tr><td>03 jours</td><td>03 jours</td><td>1 jour</td><td>3 jours</td><td>1 jour</td></tr>
    </table>
    </div>
    <div class="paper-line"><label for="exceptional">Congé exceptionnel demandé</label>
        <select id="exceptional" class="paper-value" name="exceptional">
            <option value="">Non concerné</option>
            @foreach (\App\Models\LeaveRequest::EXCEPTIONAL as $key => [$label, $duration, $limit])
                <option value="{{ $key }}" data-max="{{ $limit }}" @selected(old('exceptional') === $key)>{{ $label }} ({{ $duration }})</option>
            @endforeach
        </select>
    </div>

    <div class="paper-line"><label for="unpaid_days">Congé sans solde de</label><input id="unpaid_days" class="paper-value" type="number" name="unpaid_days" min="0" max="365" value="{{ old('unpaid_days') }}" inputmode="numeric"><span>jours</span></div>

    <div class="paper-sub">Signature de l'intéressé(e)</div>
    <input type="hidden" name="signature" data-signature-value @if ($me->signature) data-last="{{ $me->signature }}" @endif>
    <div class="paper-sign" data-signature-zone>
        <div class="paper-sign-empty" data-signature-empty>
            <span>@include('partials.icon', ['name' => 'pen'])</span>
            <p class="muted small">Le cachet (nom, signature, date et heure) figurera sur la demande.</p>
            <div class="row" style="justify-content:center">
                <button type="button" class="btn btn-dark" data-open="signature">@include('partials.icon', ['name' => 'pen']) Signer</button>
                @if ($me->signature)<button type="button" class="btn" data-signature-reuse>Signer avec ma signature</button>@else<a class="btn" href="{{ route('profile.edit') }}#signature">Enregistrer ma signature dans mon profil</a>@endif
            </div>
        </div>
        <div class="paper-sign-done" data-signature-done hidden>
            <img alt="Votre signature" data-signature-preview>
            <div class="row" style="justify-content:center">
                <button type="button" class="btn btn-sm" data-open="signature">Refaire</button>
                <button type="button" class="btn btn-sm" data-signature-clear>Effacer</button>
            </div>
        </div>
    </div>
    <p class="muted small">La demande est signée à l'envoi, avec la date et l'heure. Les signatures des chefs s'ajoutent ensuite sur la version imprimée.</p>

    <div class="row"><button class="btn btn-primary btn-lg">@include('partials.icon', ['name' => 'send']) Envoyer la demande</button><a class="btn btn-lg" href="{{ route('leaves.index') }}">Annuler</a></div>
</form>

<dialog id="signature" class="signature-dialog">
    <div class="dialog-head">
        <div><div class="eyebrow">Signature</div><h2>Signez ici</h2></div>
        <button type="button" class="iconbtn" data-close aria-label="Fermer">@include('partials.icon', ['name' => 'close'])</button>
    </div>
    <div class="dialog-body stack">
        <canvas width="600" height="240" data-signature-pad aria-label="Zone de signature"></canvas>
        <p class="muted small">Dessinez avec la souris, le doigt ou un stylet.</p>
        <div class="row"><button type="button" class="btn btn-primary" data-signature-save>Valider</button><button type="button" class="btn" data-signature-erase>Effacer</button></div>
    </div>
</dialog>
@endsection
