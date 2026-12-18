<?php

namespace App\Services\Competition;

use App\Contracts\SeriesCancellationHandler;
use App\Models\Series;
use App\Models\User;
use App\Services\Audit\AuditTrail;

/** Annulation d'une série (REGLES_METIER §6.1). À appeler dans une transaction, série verrouillée. */
class SeriesCancellation
{
    public function __construct(
        private readonly SeriesCancellationHandler $handler,
        private readonly AuditTrail $audit,
    ) {}

    public function cancel(User $actor, Series $series, string $description = 'Annulation d\'une série.'): void
    {
        $series->is_cancelled = true;
        $series->save();

        $this->audit->record($actor, 'SERIES_CANCELLED', 'series', $series->uuid, $description, ['is_cancelled' => false], ['is_cancelled' => true]);
        $this->handler->cancelled($actor, $series);
    }
}
