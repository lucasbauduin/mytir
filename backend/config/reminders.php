<?php

/*
 * Rappels automatiques (REGLES_METIER §10). La fenêtre de rattrapage n'est pas fixée par la documentation métier :
 * valeur validée de 6 heures, au-delà de laquelle un rappel manqué n'est plus envoyé.
 */
return [
    'catch_up_hours' => (int) env('REMINDERS_CATCH_UP_HOURS', 6),
];
