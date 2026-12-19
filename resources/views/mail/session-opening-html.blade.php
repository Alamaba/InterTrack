@php
    $total = collect($blocks)->sum(fn ($b) => count($b['people']));
@endphp
<!doctype html>
<html lang="fr">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"></head>
<body style="margin:0;padding:0;background:#f3f0ea;font-family:'Segoe UI',Helvetica,Arial,sans-serif;color:#10192b;-webkit-text-size-adjust:100%">
<div style="display:none;max-height:0;overflow:hidden;opacity:0">Ouverture de session : {{ $total }} agent{{ $total > 1 ? 's' : '' }} sur {{ count($blocks) }} jour{{ count($blocks) > 1 ? 's' : '' }}.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f0ea;padding:32px 12px">
<tr><td align="center">
<table role="presentation" width="580" cellpadding="0" cellspacing="0" style="max-width:580px;width:100%;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #e7e1d6">

    {{-- Bandeau : le logo de l'application et la barre dégradée de sa couleur --}}
    <tr><td style="background:#10192b;padding:22px 30px">
        <table role="presentation" cellpadding="0" cellspacing="0"><tr>
            <td style="width:34px;height:34px;border-radius:11px;background:#ff6a3d;background-image:linear-gradient(135deg,#ff6a3d,#ffb23d 55%,#0e9f8a)" align="center" valign="middle">
                <table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="width:14px;height:14px;border-radius:7px;background:#10192b;font-size:0;line-height:0">&nbsp;</td></tr></table>
            </td>
            <td style="padding-left:12px;color:#ffffff;font-size:19px;font-weight:800;letter-spacing:.2px">{{ config('app.name') }}</td>
        </tr></table>
    </td></tr>
    <tr><td style="height:4px;line-height:4px;font-size:0;background:#ff6a3d;background-image:linear-gradient(90deg,#ff6a3d,#ffb23d,#0e9f8a)">&nbsp;</td></tr>

    <tr><td style="padding:30px 30px 6px">
        <div style="font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#ff6a3d;font-weight:800">Ouverture de session</div>
        <h1 style="margin:8px 0 6px;font-size:24px;line-height:1.25;font-weight:800;color:#10192b">Merci d'autoriser les sessions <span style="color:#ff6a3d">ci-dessous</span></h1>
        <p style="margin:0;font-size:14px;line-height:1.55;color:#6c7285">Travail hors des heures de bureau, aux horaires indiqués pour chaque agent.</p>
    </td></tr>

@foreach ($blocks as $block)
    <tr><td style="padding:22px 30px 4px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffeae2;border-radius:14px 14px 0 0">
            <tr><td style="padding:14px 20px">
                <div style="font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:#c8431a;font-weight:800">{{ $block['weekend'] ? 'Week-end ou jour férié' : 'Après les heures de travail' }}</div>
                <div style="font-size:19px;font-weight:800;color:#10192b;margin-top:2px">{{ ucfirst($block['day']->translatedFormat('l d F Y')) }}</div>
            </td></tr>
        </table>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e7e1d6;border-top:0;border-radius:0 0 14px 14px;border-collapse:separate;border-spacing:0">
            @foreach ($block['people'] as $agent)
                @php $line = $loop->last ? '' : 'border-bottom:1px solid #e7e1d6;'; @endphp
                <tr>
                    <td style="padding:13px 16px;{{ $line }}">
                        <div style="font-size:15px;font-weight:700;color:#10192b">{{ $agent['name'] }}</div>
                        <div style="font-size:12px;font-family:Consolas,Menlo,monospace;color:#6c7285;margin-top:2px">{{ $agent['username'] }}</div>
                    </td>
                    <td align="right" valign="middle" style="padding:13px 16px;{{ $line }}white-space:nowrap">
                        <span style="display:inline-block;background:#10192b;color:#ffffff;border-radius:999px;padding:7px 14px;font-size:14px;font-weight:700;letter-spacing:.3px">{{ $agent['starts_at'] }} – {{ $agent['ends_at'] }}</span>
                    </td>
                </tr>
            @endforeach
        </table>
    </td></tr>
@endforeach

    <tr><td style="padding:24px 30px 30px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#daf3ee;border-radius:12px">
            <tr><td style="padding:14px 18px;font-size:14px;line-height:1.5;color:#08705f">
                <strong>✓ Liste arrêtée à {{ config('access.cutoff') }}</strong> : demandes déposées avant l'heure limite, transmises automatiquement.
            </td></tr>
        </table>
    </td></tr>
</table>
<p style="margin:16px 0 0;font-size:12px;color:#9da7bf">Message envoyé automatiquement par {{ config('app.name') }}.</p>
</td></tr>
</table>
</body>
</html>
