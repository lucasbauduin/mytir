<?php

namespace App\Contracts;

use App\Models\Registration;

/** Point d'extension : la table des résultats n'existe qu'à partir du lot B de la Phase 7. */
interface RegistrationResultInspector
{
    /** Un résultat courant existe pour l'inscription (REGLES_METIER §8.2). */
    public function hasResult(Registration $registration): bool;
}
