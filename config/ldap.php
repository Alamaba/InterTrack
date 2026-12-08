<?php

return [

    // Activé : tous les comptes, sauf les administrateurs, se connectent avec leur compte de l'annuaire.
    'enabled' => (bool) env('LDAP_ENABLED', false),

    // Un ou plusieurs serveurs, séparés par un espace. Seul ldaps:// est accepté.
    'hosts' => preg_split('/\s+/', trim((string) env('LDAP_HOSTS', '')), -1, PREG_SPLIT_NO_EMPTY),

    // Compte de service en lecture seule, utilisé pour retrouver les personnes.
    'bind_dn' => env('LDAP_BIND_DN'),
    'bind_password' => env('LDAP_BIND_PASSWORD'),

    'base_dn' => env('LDAP_BASE_DN'),

    // Certificat de l'autorité qui a signé celui du serveur (format PEM).
    'ca_file' => env('LDAP_CA_FILE') ?: storage_path('app/ldap/ca.pem'),

];
