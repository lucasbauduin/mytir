<?php

/*
 * Invitations, activation et réinitialisation de mot de passe (Phase 2, lot B).
 * La durée de validité de l'invitation n'est pas fixée par la documentation métier :
 * valeur de départ configurable (7 jours).
 */
return [
    'invitation_ttl_hours' => (int) env('INVITATION_TTL_HOURS', 168),
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),
    'throttle' => [
        // Tentatives par minute sur les endpoints publics.
        'activation_per_minute' => (int) env('ACTIVATION_THROTTLE_PER_MINUTE', 10),
        'password_reset_per_minute' => (int) env('PASSWORD_RESET_THROTTLE_PER_MINUTE', 5),
        'password_reset_per_email_per_minute' => (int) env('PASSWORD_RESET_EMAIL_THROTTLE_PER_MINUTE', 3),
    ],
];
