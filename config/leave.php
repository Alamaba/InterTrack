<?php

return [

    // Mentions imprimées sur la demande de congé.
    'city' => env('LEAVE_CITY', 'Djibouti'),
    'employer' => env('LEAVE_EMPLOYER', ''),
    'director' => env('LEAVE_DIRECTOR', 'Direction Générale'),

    // En-tête (logo et titres de l'établissement) : image PNG, en haut de la feuille. Facultatif.
    'header' => env('LEAVE_HEADER') ?: storage_path('app/leave/header.png'),

    // En-tête de la fiche d'autorisation d'absence (bandeau plus large) ; à défaut, celui de la demande de congé.
    'absence_header' => env('LEAVE_ABSENCE_HEADER') ?: storage_path('app/leave/absence-header.png'),

];
