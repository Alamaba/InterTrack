<?php

return [

    // Heure limite des demandes d'ouverture de session hors des heures de travail.
    // Un jour travaillé : avant cette heure le jour même. Week-end ou jour férié : avant cette heure le dernier jour travaillé qui précède.
    'cutoff' => env('ACCESS_CUTOFF', '15:00'),

    // MODE ESSAI (jamais en production) : ignore l'heure limite des demandes de session et les horaires de travail
    // (le service est toujours ouvert : on peut signaler un départ à toute heure) pour pouvoir tester un week-end ou le soir.
    // Garde-fou : sans effet quand APP_ENV=production, même si la ligne est restée dans le .env.
    'relax' => env('APP_ENV') !== 'production' && (bool) env('ACCESS_RELAX', false),

    // Nom de l'équipe qui ouvre les sessions, tel qu'il s'affiche dans l'application.
    'team' => env('ACCESS_TEAM', 'DSI-Système'),

    // Qui reçoit le courriel d'ouverture de session quand une demande est autorisée (adresses séparées par des virgules).
    'mail_to' => array_values(array_filter(array_map('trim', explode(',', (string) env('ACCESS_MAIL_TO', ''))))),

];
