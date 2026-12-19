Bonjour,

Merci d'autoriser l'ouverture de session pour les agents suivants :
@foreach ($blocks as $block)

{{ ucfirst($block['day']->translatedFormat('l d/m/Y')) }} ({{ $block['weekend'] ? 'week-end ou jour férié' : 'après les heures de travail' }})
@foreach ($block['people'] as $p)
 - {{ $p['name'] }} ({{ $p['username'] }}) : de {{ $p['starts_at'] }} à {{ $p['ends_at'] }}
@endforeach
@endforeach

Liste arrêtée à {{ config('access.cutoff') }}, envoyée automatiquement.

Cordialement,
{{ config('app.name') }}
