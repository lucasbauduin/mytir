<?php

namespace App\Services\Registration;

use App\Contracts\SeriesCancellationHandler;
use App\Enums\RegistrationCancellationReason;
use App\Models\Series;
use App\Models\User;

/**
 * Annulation d'une série : annule ses inscriptions confirmées dans la même transaction (REGLES_METIER §6.1).
 * Ne réinscrit jamais automatiquement ; notifications et e-mails relèvent de la Phase 8.
 */
class CancelSeriesRegistrations implements SeriesCancellationHandler
{
    public function __construct(private readonly RegistrationCancellation $cancellation) {}

    public function cancelled(User $actor, Series $series): void
    {
        $this->cancellation->cancelConfirmedOfSeries(
            $series, $actor, RegistrationCancellationReason::SeriesCancelled, 'Annulation d\'une inscription du fait de l\'annulation de la série.',
        );
    }
}
