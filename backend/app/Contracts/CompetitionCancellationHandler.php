<?php

namespace App\Contracts;

use App\Models\Competition;

/**
 * Point d'extension : annulation des séries et des inscriptions confirmées (Phases 5 et 6).
 * Appelé dans la transaction d'annulation, après verrouillage de la compétition.
 * L'implémentation ne doit jamais supprimer d'inscription ni de résultat.
 */
interface CompetitionCancellationHandler
{
    public function cancel(Competition $competition): void;
}
