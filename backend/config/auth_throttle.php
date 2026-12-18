<?php

/*
 * Limitation progressive des tentatives de connexion (REGLES_METIER §2).
 * Au-delà du seuil d'échecs consécutifs, chaque nouvel échec impose une attente
 * plus longue (paliers en secondes, le dernier palier est plafonné).
 * Jamais de blocage définitif : les compteurs expirent et un succès remet le compte à zéro.
 * Les paliers ne sont pas fixés par la documentation : valeurs de départ configurables.
 */
return [
    'account' => [
        'threshold' => (int) env('LOGIN_THROTTLE_ACCOUNT_THRESHOLD', 5),
        'delays' => [60, 300, 900, 1800],
    ],
    'ip' => [
        'threshold' => (int) env('LOGIN_THROTTLE_IP_THRESHOLD', 20),
        'delays' => [60, 300, 900, 1800],
    ],
    // Durée (secondes) sans nouvel échec après laquelle le compteur repart à zéro.
    'decay_seconds' => (int) env('LOGIN_THROTTLE_DECAY_SECONDS', 86400),
];
