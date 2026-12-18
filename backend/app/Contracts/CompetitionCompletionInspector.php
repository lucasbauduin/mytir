<?php

namespace App\Contracts;

use App\Models\Competition;

/**
 * Point d'extension : conditions de fin de REGLES_METIER §8.3 (séries terminées ou annulées,
 * présences renseignées, résultats des présents). Séries, présences et résultats n'existent
 * qu'à partir des Phases 5 à 7.
 */
interface CompetitionCompletionInspector
{
    public function canFinish(Competition $competition): bool;
}
