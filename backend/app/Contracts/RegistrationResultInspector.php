<?php

namespace App\Contracts;

use App\Models\Registration;

/** Un résultat courant existe-t-il pour l'inscription (table `results`). */
interface RegistrationResultInspector
{
    /** Un résultat courant existe pour l'inscription (REGLES_METIER §8.2). */
    public function hasResult(Registration $registration): bool;
}
