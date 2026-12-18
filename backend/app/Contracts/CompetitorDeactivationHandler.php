<?php

namespace App\Contracts;

use App\Models\User;

/**
 * Point d'extension appelé lors de la désactivation d'un compétiteur (lot D).
 * Phase 6 y branchera l'annulation des inscriptions futures (table registrations absente en Phase 2).
 */
interface CompetitorDeactivationHandler
{
    public function handle(User $competitor): void;
}
