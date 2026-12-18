<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionCompletionInspector;
use App\Models\Competition;

/**
 * Conditions de fin de REGLES_METIER §8.3 : « toutes les séries sont terminées ou annulées ».
 * Aucun état « terminée » n'est défini pour une série (seul `is_cancelled` existe) et aucune
 * règle fondée sur les dates n'est validée : aucune série ne bloque donc le passage à FINISHED.
 * Les conditions de présences et de résultats seront ajoutées aux Phases 6 et 7.
 */
class SeriesCompletionInspector implements CompetitionCompletionInspector
{
    public function canFinish(Competition $competition): bool
    {
        return true;
    }
}
