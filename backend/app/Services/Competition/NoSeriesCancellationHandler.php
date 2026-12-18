<?php

namespace App\Services\Competition;

use App\Contracts\SeriesCancellationHandler;
use App\Models\Series;
use App\Models\User;

/** Implémentation neutre : la table des inscriptions n'existe qu'à partir de la Phase 6. */
class NoSeriesCancellationHandler implements SeriesCancellationHandler
{
    public function cancelled(User $actor, Series $series): void {}
}
