<?php

namespace App\Contracts;

use App\Models\Competition;
use App\Models\User;

/**
 * Appelé dans la transaction d'annulation d'une compétition, après verrouillage de celle-ci.
 * L'implémentation ne doit jamais supprimer d'inscription ni de résultat.
 */
interface CompetitionCancellationHandler
{
    public function cancel(User $actor, Competition $competition): void;
}
