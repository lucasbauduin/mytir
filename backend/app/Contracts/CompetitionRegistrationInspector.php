<?php

namespace App\Contracts;

use App\Models\Competition;

/** Point d'extension : la table des inscriptions n'existe qu'à partir de la Phase 6. */
interface CompetitionRegistrationInspector
{
    public function hasRegistrations(Competition $competition): bool;
}
