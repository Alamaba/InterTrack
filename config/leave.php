<?php

return [

    // Mentions imprimées sur la demande de congé.
    'city' => env('LEAVE_CITY', 'Djibouti'),
    'employer' => env('LEAVE_EMPLOYER', ''),
    'director' => env('LEAVE_DIRECTOR', 'Direction Générale'),

    // En-tête (logo et titres de l'établissement) : image PNG, en haut de la feuille. Facultatif.
    'header' => env('LEAVE_HEADER') ?: storage_path('app/leave/header.png'),

];
