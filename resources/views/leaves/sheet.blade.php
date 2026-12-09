@php
    $months = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun', 'Jul', 'Aoû', 'Sep', 'Oct', 'Nov', 'Déc'];
    $written = $leave->created_at->copy();
    $header = \App\Support\LeavePdf::header();
    $organisation = config('leave.employer') ?: config('app.name');
    $civilities = ['Mme', 'Mlle', 'Mr'];
    $person = mb_convert_case(mb_strtolower($leave->name), MB_CASE_TITLE);
@endphp
{{-- Mise en page par tableaux : elle doit s'afficher à l'identique à l'écran et dans dompdf. --}}
<style>
    /* Mêmes valeurs que le formulaire d'origine (dm.html) : la feuille remplit la page A4. */
    .sheet { padding: 0.35cm 1cm 0.3cm; color: #000; font-family: Helvetica, Arial, sans-serif; font-size: 16px; line-height: 1.15; }
    .sheet table { width: 100%; border-collapse: collapse; }
    .sheet .s-head { width: 100%; height: auto; margin-bottom: 18px; }
    .sheet .s-head-text { font-size: 22px; font-weight: bold; text-align: center; margin-bottom: 30px; }
    .sheet h2 { text-align: center; font-size: 20px; font-weight: bold; margin: 24px 0 20px; }
    .sheet .s-right { text-align: right; padding: 14px 0 0; }
    .sheet .s-line { margin: 15px 0; }
    .sheet .s-line td { height: 30px; padding: 0; vertical-align: bottom; }
    .sheet .s-lab { white-space: nowrap; width: 1%; padding-right: 5px; }
    .sheet .s-val { text-align: center; font-weight: bold; font-family: Georgia, 'Times New Roman', serif; font-size: 15px; letter-spacing: 0.5px; border-bottom: 1px dotted #000; }
    .sheet .s-sep { white-space: nowrap; width: 1%; padding: 0 5px; }
    .sheet .s-dots { border-bottom: 1px dotted #000; padding: 0 6px; }
    .sheet .s-radio { display: inline-block; width: 10px; height: 10px; border: 1px solid #333; border-radius: 7px; margin-right: 4px; }
    .sheet .s-radio.s-on { background: #333; }
    .sheet .s-off { text-decoration: line-through; }
    .sheet .s-civ { white-space: nowrap; width: 1%; padding-right: 10px; }
    .sheet .s-civ span.s-c { margin-right: 14px; }
    .sheet h3 { font-size: 16px; text-decoration: underline; margin: 15px 0 5px; }
    .sheet .s-grid th, .sheet .s-grid td { border: 1px solid #000; padding: 8px; text-align: center; font-size: 14px; }
    .sheet .s-grid th { font-weight: bold; }
    .sheet .s-grid td { height: 40px; }
    .sheet .s-grid .s-dim { color: #9a9a9a; }
    .sheet .s-grid .s-pick { background: #d9d9d9; border: 2px solid #000; }
    .sheet .s-none { font-weight: normal; font-style: italic; text-decoration: none; color: #777; font-size: 13px; }
    .sheet .s-sign th, .sheet .s-sign td { border: 1px solid #000; padding: 8px; text-align: center; font-size: 14px; }
    .sheet .s-sign td { height: 60px; vertical-align: top; padding: 5px; }
    .sheet .s-sign .s-title { border-bottom: 0; }
    .sheet .s-box { border-left: 1.5px solid #000; border-top: 1.5px solid #000; border-bottom: 1.5px solid #000; padding: 3px 5px 2px; text-align: left; margin: 2px 0 3px; }
    .sheet .s-box .s-who { font-size: 10px; font-weight: bold; }
    .sheet .s-box img { display: block; width: 110px; height: 46px; margin: 3px 0 3px 22px; }
    .sheet .s-box .s-when { font-size: 8px; }
    .sheet .s-note { margin-top: 5px; font-size: 12px; font-style: italic; }
</style>

<div class="sheet">
    @if ($header)
        <img class="s-head" src="{{ $header }}" alt="">
    @else
        <div class="s-head-text">{{ $organisation }}</div>
    @endif

    <table><tr><td class="s-right">{{ config('leave.city') }}, le <span class="s-dots">{{ $written->format('d') }} {{ $months[$written->month - 1] }} {{ $written->year }}</span></td></tr></table>

    <h2>DEMANDE DE CONGE</h2>

    <table class="s-line"><tr>
        <td class="s-civ">
            @foreach ($civilities as $civility)
                <span class="s-c @if ($leave->civility !== $civility) s-off @endif"><span class="s-radio @if ($leave->civility === $civility) s-on @endif"></span>{{ $civility }}</span>
            @endforeach
        </td>
        <td class="s-val">{{ $person }}</td>
    </tr></table>

    <table class="s-line"><tr><td class="s-lab">Employé(e)</td><td class="s-val">{{ $leave->employee }}</td></tr></table>
    <table class="s-line"><tr><td class="s-lab">Au service :</td><td class="s-val">{{ $leave->unit }}</td></tr></table>
    <table class="s-line"><tr><td class="s-lab">Demande de</td><td class="s-val">{{ $leave->working_days }}</td><td class="s-sep">jours de congé (jours ouvrables)</td></tr></table>
    <table class="s-line"><tr>
        <td class="s-lab">Du</td><td class="s-val">{{ $leave->starts_on->format('d/m/Y') }}</td>
        <td class="s-sep">au</td><td class="s-val">{{ $leave->ends_on->format('d/m/Y') }}</td>
        <td class="s-sep">inclus</td>
    </tr></table>
    <table class="s-line"><tr><td class="s-lab">Nombre de jours fériés inclus</td><td class="s-val">{{ $leave->days_off }}</td></tr></table>
    <table class="s-line"><tr><td class="s-lab">Date de reprise de travail</td><td class="s-val">{{ $leave->resumes_on->format('d/m/Y') }}</td></tr></table>

    @php
        $heads = [
            'marriage' => "Congé de mariage de l'intéressé(e)",
            'paternity' => 'Congé de Paternité',
            'child_marriage' => "Congé de mariage de l'enfant",
            'death_close' => 'Congé (suite au Décès)<br>- Conjoint<br>- Enfant<br>- Père<br>- Mère',
            'death_other' => 'Congé (suite au décès)<br>- Belle-mère<br>- Beau-père<br>- Frère<br>- Sœur',
        ];
    @endphp
    <h3>Congés exceptionnels :@if (! $leave->exceptional) <span class="s-none">&nbsp;non concerné</span>@endif</h3>
    <table class="s-grid">
        <tr>
            @foreach ($heads as $key => $head)
                <th @class(['s-pick' => $leave->exceptional === $key, 's-dim' => $leave->exceptional !== $key])>{!! $head !!}</th>
            @endforeach
        </tr>
        <tr>
            @foreach ($heads as $key => $head)
                <td @class(['s-pick' => $leave->exceptional === $key, 's-dim' => $leave->exceptional !== $key])>{{ \App\Models\LeaveRequest::EXCEPTIONAL[$key][1] }}@if ($leave->exceptional === $key)<br><b><span style="font-family: DejaVu Sans, sans-serif;">&#10003;</span> Demandé</b>@endif</td>
            @endforeach
        </tr>
    </table>

    <table class="s-line"><tr><td class="s-lab">Congé sans solde de</td><td class="s-val">{{ $leave->unpaid_days ?: '' }}</td><td class="s-sep">jours</td></tr></table>

    <table class="s-sign" style="margin-top:15px">
        <tr><th colspan="5" class="s-title">Signatures</th></tr>
        <tr>
            <th style="width:30%">Intéressé(e)</th>
            <th>Chef de section</th>
            <th>Chef du service</th>
            <th>Chef du Département</th>
            <th>{{ config('leave.director') }}</th>
        </tr>
        <tr>
            <td>
                <div class="s-box">
                    <div class="s-who">{{ $leave->civility }} {{ $person }}</div>
                    <img src="{{ $leave->signature }}" alt="Signature">
                    <div class="s-when">{{ $leave->created_at->format('d/m/Y H:i:s') }}(UTC{{ $leave->created_at->format('P') }}) &nbsp; <b>{{ $organisation }}</b></div>
                </div>
            </td>
            <td></td><td></td><td></td><td></td>
        </tr>
    </table>

    <div class="s-note">** personnel d'encadrement et de direction / médecins<br>** à remplir obligatoirement</div>
</div>
