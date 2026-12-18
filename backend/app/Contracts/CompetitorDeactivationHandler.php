<?php

namespace App\Contracts;

use App\Models\User;

/**
 * Point d'extension appelé lors de la désactivation d'un compétiteur (lot D).
 * `CancelFutureRegistrations` y annule les inscriptions futures (Phase 6, lot B).
 */
interface CompetitorDeactivationHandler
{
    public function handle(User $competitor, User $actor): void;
}
