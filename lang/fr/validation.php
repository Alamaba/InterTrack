<?php

return [
    'required' => 'Le champ :attribute est obligatoire.',
    'required_if' => 'Le champ :attribute est obligatoire.',
    'string' => 'Le champ :attribute doit être un texte.',
    'integer' => 'Le champ :attribute doit être un nombre.',
    'date' => 'Le champ :attribute doit être une date valide.',
    'after' => 'Le champ :attribute doit être dans le futur.',
    'unique' => 'Cette valeur du champ :attribute est déjà utilisée.',
    'exists' => 'La valeur choisie pour :attribute est invalide.',
    'enum' => 'La valeur choisie pour :attribute est invalide.',
    'regex' => 'Le format du champ :attribute est invalide (lettres sans accent, chiffres, point, tiret).',
    'confirmed' => 'La confirmation du champ :attribute ne correspond pas.',
    'current_password' => 'Le mot de passe actuel est incorrect.',
    'max' => ['string' => 'Le champ :attribute ne doit pas dépasser :max caractères.', 'file' => 'Le fichier ne doit pas dépasser :max Ko.'],
    'min' => ['string' => 'Le champ :attribute doit contenir au moins :min caractères.'],
    'image' => 'Le fichier doit être une image.',
    'mimes' => 'Formats acceptés : :values.',
    'dimensions' => 'Les dimensions de l\'image sont trop grandes.',
    'uploaded' => 'Le fichier est trop lourd ou n\'a pas pu être envoyé.',
    'in' => 'La valeur choisie pour :attribute est invalide.',
    'attributes' => [
        'photo' => 'photo', 'minutes' => 'durée', 'extension_note' => 'raison',
        'name' => 'nom', 'username' => 'identifiant', 'password' => 'mot de passe', 'current_password' => 'mot de passe actuel',
        'phone' => 'téléphone', 'role' => 'rôle', 'department_id' => 'département', 'service_id' => 'service', 'section_id' => 'section',
        'type' => 'type', 'destination' => 'lieu', 'reason' => 'motif', 'expected_return_at' => 'retour prévu', 'refusal_reason' => 'raison du refus',
    ],
];
