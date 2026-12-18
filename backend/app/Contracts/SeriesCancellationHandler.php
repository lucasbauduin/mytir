<?php

namespace App\Contracts;

use App\Models\Series;
use App\Models\User;

/**
 * Point d'extension : suites de l'annulation d'une série (Phases 6 et 8) — annulation des
 * inscriptions confirmées, libération des places, notifications et e-mails.
 * Appelé dans la transaction, la série étant déjà marquée annulée. Ne doit jamais supprimer
 * d'inscription ni de résultat.
 */
interface SeriesCancellationHandler
{
    public function cancelled(User $actor, Series $series): void;
}
