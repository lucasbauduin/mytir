<?php

/*
 * Invitations, activation, mot de passe et changement d'e-mail (Phase 2, lots B et C).
 * La durée de validité de l'invitation n'est pas fixée par la documentation métier :
 * valeur de départ configurable (7 jours).
 */
return [
    'invitation_ttl_hours' => (int) env('INVITATION_TTL_HOURS', 168),
    // Valeurs de départ configurables, non fixées par la documentation métier (lot C).
    'email_change_ttl_hours' => (int) env('EMAIL_CHANGE_TTL_HOURS', 24),
    'reauth_window_minutes' => (int) env('REAUTH_WINDOW_MINUTES', 10),
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),
    'throttle' => [
        // Tentatives par minute sur les endpoints publics.
        'activation_per_minute' => (int) env('ACTIVATION_THROTTLE_PER_MINUTE', 10),
        'password_reset_per_minute' => (int) env('PASSWORD_RESET_THROTTLE_PER_MINUTE', 5),
        'email_change_confirm_per_minute' => (int) env('EMAIL_CHANGE_CONFIRM_THROTTLE_PER_MINUTE', 10),
        // Requêtes par minute et par utilisateur authentifié (hors exports, qui ont leur propre limite).
        'api_per_minute' => (int) env('API_THROTTLE_PER_MINUTE', 120),
        'password_reset_per_email_per_minute' => (int) env('PASSWORD_RESET_EMAIL_THROTTLE_PER_MINUTE', 3),
    ],
];
