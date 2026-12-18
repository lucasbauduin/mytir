<?php

return [
    'required' => 'Le champ :attribute est obligatoire.',
    'string' => 'Le champ :attribute doit être une chaîne de caractères.',
    'email' => 'Le champ :attribute doit être une adresse e-mail valide.',
    'max' => ['string' => 'Le champ :attribute ne doit pas dépasser :max caractères.'],
    'confirmed' => 'La confirmation du champ :attribute ne correspond pas.',
    'unique' => 'Cette valeur du champ :attribute est déjà utilisée.',
    'password' => [
        'min' => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'min' => ['string' => 'Le champ :attribute doit contenir au moins :min caractères.'],
    'attributes' => [
        'email' => 'adresse e-mail',
        'password' => 'mot de passe',
        'first_name' => 'prénom',
        'last_name' => 'nom',
    ],
];
