<?php

namespace App\Contracts;

use App\Models\Competition;

/**
 * Conditions de fin de REGLES_METIER §8.3 (séries terminées ou annulées, présences renseignées,
 * résultats des présents).
 */
interface CompetitionCompletionInspector
{
    /** Code 422 stable de la première condition non remplie, ou null si la compétition peut passer à FINISHED. */
    public function unmetCondition(Competition $competition): ?string;
}
