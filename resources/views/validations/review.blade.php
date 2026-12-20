@extends('layouts.app')
@section('title', 'Approuver et signer')

@section('content')
@php
    $start = $default;
    $name = mb_convert_case(mb_strtolower($departure->user->name), MB_CASE_TITLE);
@endphp
<div class="hero">
    <div><div class="eyebrow">Départ personnel · à approuver</div><h1>Approuver <span>et signer</span></h1>
    <p>{{ $name }} · {{ $departure->unitName() }} · @if ($departure->planned_start_at)départ à {{ $departure->planned_start_at->format('H:i') }}, @endif retour prévu à {{ $departure->expected_return_at->format('H:i') }}</p></div>
</div>

<form method="post" action="{{ route('validations.approve', $departure) }}" class="stack" data-absence-sign data-signer="{{ mb_convert_case(mb_strtolower(auth()->user()->name), MB_CASE_TITLE) }}"
      data-x="{{ $start['x'] }}" data-y="{{ $start['y'] }}" data-w="{{ $start['w'] }}">
    @csrf
    <input type="hidden" name="signature" data-sig-value @if ($last) data-last="{{ $last }}" @endif>
    <input type="hidden" name="x" value="{{ $start['x'] }}" data-sig-x>
    <input type="hidden" name="y" value="{{ $start['y'] }}" data-sig-y>

    <section class="card stack">
        <div class="row between" style="flex-wrap:wrap;gap:12px">
            <div><span class="muted small">Motif de la demande</span><div><strong>{{ $departure->reason }}</strong>@if ($departure->destination) <span class="muted">· {{ $departure->destination }}</span>@endif</div></div>
            <div class="small muted">Demandé {{ $departure->created_at->diffForHumans() }}</div>
        </div>
        <div class="row between" style="flex-wrap:wrap;gap:12px">
            <div class="row" style="flex-wrap:wrap">
                @if ($last)
                    <button type="button" class="btn btn-dark" data-sig-reuse>@include('partials.icon', ['name' => 'pen']) <span data-sig-label>Signer avec ma signature</span></button>
                    <button type="button" class="btn" data-open="absence-signature">Dessiner une autre</button>
                @else
                    <button type="button" class="btn btn-dark" data-open="absence-signature">@include('partials.icon', ['name' => 'pen']) <span data-sig-label>Signer</span></button>
                    <a class="btn" href="{{ route('profile.edit') }}#signature">Enregistrer ma signature dans mon profil</a>
                @endif
            </div>
            <label class="sig-size">Taille <input type="range" min="10" max="60" step="1" value="{{ $start['w'] }}" name="w" data-sig-size disabled></label>
        </div>
        <p class="muted small" data-sig-help>Signez d'abord : la signature apparaît sur la fiche, glissez-la où vous voulez. Le départ prend effet à l'approbation.</p>
        @error('signature')<div class="error">{{ $message }}</div>@enderror
    </section>

    <div class="sheet-scroll"><div class="sheet-page auth auth-page" data-sig-page>
        @include('departures._authorization', ['editable' => true])
    </div></div>

    <section class="card row between" style="flex-wrap:wrap;gap:12px">
        <a class="btn" href="{{ route('validations.index') }}">Retour</a>
        <button class="btn btn-ok btn-lg" data-sig-save disabled>@include('partials.icon', ['name' => 'check']) Approuver et signer</button>
    </section>
</form>

<form method="post" action="{{ route('validations.refuse', $departure) }}" class="card row" style="margin-top:18px;flex-wrap:wrap" data-confirm="Refuser la demande de {{ $name }} ?">
    @csrf
    <input name="refusal_reason" maxlength="200" placeholder="Raison du refus (facultatif)" aria-label="Raison du refus" style="flex:1;min-width:220px" data-keep>
    <button class="btn btn-danger">Refuser la demande</button>
</form>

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
