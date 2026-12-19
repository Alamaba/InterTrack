@extends('layouts.app')
@section('title', 'Signer la fiche')

@section('content')
@php $start = $sig ?? $default; @endphp
<div class="hero">
    <div><div class="eyebrow">Fiche d'autorisation d'absence</div><h1>Signer <span>la fiche</span></h1>
    <p>{{ mb_convert_case(mb_strtolower($departure->user->name), MB_CASE_TITLE) }} · signez, puis faites glisser la signature à l'endroit voulu.</p></div>
</div>

<form method="post" action="{{ route('departures.authorization.sign.store', $departure) }}" class="card stack" style="margin-bottom:18px" data-absence-sign data-signer="{{ mb_convert_case(mb_strtolower(auth()->user()->name), MB_CASE_TITLE) }}"
      data-x="{{ $start['x'] }}" data-y="{{ $start['y'] }}" data-w="{{ $start['w'] }}" @if ($sig) data-signed @endif>
    @csrf
    <input type="hidden" name="signature" data-sig-value @if ($last) data-last="{{ $last }}" @endif>
    <input type="hidden" name="x" value="{{ $start['x'] }}" data-sig-x>
    <input type="hidden" name="y" value="{{ $start['y'] }}" data-sig-y>
    <div class="row between" style="flex-wrap:wrap;gap:12px">
        <div class="row" style="flex-wrap:wrap">
            @if ($last)
                    <button type="button" class="btn btn-dark" data-sig-reuse>@include('partials.icon', ['name' => 'pen']) <span data-sig-label>Signer avec ma signature</span></button>
                    <button type="button" class="btn" data-open="absence-signature">Dessiner une autre</button>
                @else
                    <button type="button" class="btn btn-dark" data-open="absence-signature">@include('partials.icon', ['name' => 'pen']) <span data-sig-label>Signer</span></button>
                    <a class="btn" href="{{ route('profile.edit') }}#signature">Enregistrer ma signature dans mon profil</a>
                @endif
            @if ($sig)<button type="submit" class="btn btn-danger" name="remove" value="1" formnovalidate data-confirm="Retirer la signature de la fiche ?">Retirer</button>@endif
        </div>
        <label class="sig-size">Taille <input type="range" min="10" max="60" step="1" value="{{ $start['w'] }}" name="w" data-sig-size @disabled(! $sig)></label>
    </div>
    <p class="muted small" data-sig-help>{{ $sig ? 'Glissez la signature sur la fiche pour la déplacer ; elle se répète sur les deux exemplaires.' : 'Signez d\'abord : la signature apparaît sur la fiche et se déplace avec la souris ou le doigt.' }}</p>
    @error('signature')<div class="error">{{ $message }}</div>@enderror
    <div class="row">
        <button class="btn btn-primary" name="then" value="download" data-sig-save @disabled(! $sig)>@include('partials.icon', ['name' => 'download']) Enregistrer et télécharger</button>
        <button class="btn" name="then" value="stay" data-sig-save @disabled(! $sig)>Enregistrer</button>
        <a class="btn" href="{{ route('departures.authorization', $departure) }}">Télécharger sans modifier</a>
        <a class="btn" href="{{ route('validations.index') }}">Retour</a>
    </div>
</form>

<div class="sheet-scroll"><div class="sheet-page auth auth-page" data-sig-page>
    @include('departures._authorization', ['editable' => true])
</div></div>

<dialog id="absence-signature" class="signature-dialog">
    <div class="dialog-head">
        <div><div class="eyebrow">Signature</div><h2>Signez ici</h2></div>
        <button type="button" class="iconbtn" data-close aria-label="Fermer">@include('partials.icon', ['name' => 'close'])</button>
    </div>
    <div class="dialog-body stack">
        <canvas width="600" height="240" data-signature-pad aria-label="Zone de signature"></canvas>
        <p class="muted small">Dessinez avec la souris, le doigt ou un stylet.</p>
        <div class="row"><button type="button" class="btn btn-primary" data-sig-ok>Valider</button><button type="button" class="btn" data-sig-erase>Effacer</button></div>
    </div>
</dialog>
@endsection
