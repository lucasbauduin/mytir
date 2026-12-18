<?php

namespace App\Contracts;

use App\Models\Series;

/** Point d'extension : la table des inscriptions n'existe qu'à partir de la Phase 6. */
interface SeriesRegistrationInspector
{
    /** Nombre d'inscriptions confirmées de la série. */
    public function confirmedCount(Series $series): int;

    /** Existence d'inscriptions de toute nature, y compris annulées (historique). */
    public function hasHistory(Series $series): bool;
}
