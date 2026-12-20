<style>
    .auth table { width: 100%; border-collapse: collapse; }
    .auth .slip { position: relative; height: 13.9cm; overflow: hidden; }
    .auth .sig { position: absolute; height: auto; }
    .auth .cut { border-top: 1px solid #000; margin: 0 0 6px; height: 0; }
    .auth .banner { width: 100%; height: auto; }
    .auth .org { font-family: 'Times New Roman', Times, serif; font-weight: bold; font-size: 14px; margin: 14px 0 0; }
    .auth .right { text-align: right; padding-right: 10px; }
    .auth .box { width: 8.2cm; margin: 14px auto 16px; border: 1px solid #000; text-align: center; padding: 16px 0; }
    .auth .box span { font-weight: bold; font-size: 14px; background: #c8c8c8; padding: 1px 3px; }
    .auth .line td { height: 28px; vertical-align: bottom; padding: 0; }
    .auth .line td.lab { white-space: nowrap; width: 1%; padding-right: 8px; }
    .auth .val { border-bottom: 1px dotted #000; font-weight: bold; padding: 0 6px; }
    .auth .line td.sep { white-space: nowrap; width: 1%; padding: 0 8px; }
    .auth .visas { margin-top: 22px; }
    .auth .visas td { width: 33%; vertical-align: top; font-weight: bold; font-size: 13px; line-height: 1.35; padding: 0; }
</style>
@php
    $user = $departure->user;
    $name = mb_convert_case(mb_strtolower($user->name), MB_CASE_TITLE);
    $employer = config('leave.employer') ?: 'CNSS';
    // Titre donné par l'administrateur (« Admin DB »…), à défaut le rôle et l'unité.
    $quality = $user->job_title ?: $user->role->label().', '.$departure->unitName();
    // Avant l'approbation (aperçu), la fiche prend l'instant présent pour date et heure de départ.
    $issued = $departure->validated_at ?? now();
    $left = $departure->planned_start_at ?? $departure->departed_at ?? $issued;
    $place = $departure->destination ?: $departure->reason;
    $sig = $sig ?? null;
@endphp
<div class="auth-slips">
@foreach ([1, 2] as $copy)
    <div class="slip" data-slip="{{ $copy }}">
        @if ($header)<img class="banner" src="{{ $header }}" alt="">@endif

        <div class="org">DEPARTEMENT ADMINISTRATIF</div>
        <div class="org" style="margin-top:10px">Service Personnel et Paie</div>
        <div class="right" style="margin-top:2px">Djibouti, le <span class="val" style="padding:0 4px">{{ $issued->format('d/m/Y') }}</span></div>

        <div class="box"><span>AUTORISATION D’ABSENCE</span></div>

        <table class="line"><tr><td class="lab">M. Mme, Melle</td><td class="val">{{ $name }}</td></tr></table>
        <table class="line"><tr><td class="lab">Employé à la {{ $employer }} en qualité</td><td class="val">{{ $quality }}</td></tr></table>
        <table class="line"><tr>
            <td class="lab">Doit s’absenter de</td><td class="val" style="width:22%">{{ $left->format('H:i') }}</td>
            <td class="sep">Heure à</td><td class="val" style="width:22%">{{ $departure->expected_return_at->format('H:i') }}</td>
            <td class="sep">heure</td><td class="val" style="width:22%">{{ $left->format('d/m/Y') }}</td>
        </tr></table>
        <table class="line"><tr><td class="lab">Pour se rendre</td><td class="val">{{ $place }}</td></tr></table>

        <table class="visas"><tr>
            @foreach (['Chef de section', 'Chef de Service', 'Chef de Département'] as $title)
                <td>Visa du<br>{{ $title }}</td>
            @endforeach
        </tr></table>

        @if ($sig || ($editable ?? false))
            <img class="sig" alt="Signature" data-sig="{{ $copy }}" @if ($sig) src="{{ $sig['src'] }}" style="left:{{ $sig['x'] }}%;top:{{ $sig['y'] }}%;width:{{ $sig['w'] }}%" @else hidden @endif>
        @endif
    </div>
    @if ($copy === 1)<div class="cut"></div>@endif
@endforeach
</div>
