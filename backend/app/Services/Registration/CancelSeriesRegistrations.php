<?php

namespace App\Services\Registration;

use App\Contracts\SeriesCancellationHandler;
use App\Enums\RegistrationCancellationReason;
use App\Models\Series;
use App\Models\User;
use App\Services\Notification\BusinessNotifier;

/**
 * Annulation d'une série : annule ses inscriptions confirmées dans la même transaction (REGLES_METIER §6.1).
 * Ne réinscrit jamais automatiquement ; chaque compétiteur touché est notifié (notification interne et e-mail).
 */
class CancelSeriesRegistrations implements SeriesCancellationHandler
{
    public function __construct(private readonly RegistrationCancellation $cancellation, private readonly BusinessNotifier $notifier) {}

    public function cancelled(User $actor, Series $series): void
    {
        $cancelled = $this->cancellation->cancelConfirmedOfSeries(
            $series, $actor, RegistrationCancellationReason::SeriesCancelled, 'Annulation d\'une inscription du fait de l\'annulation de la série.',
        );
        $this->notifier->seriesCancelled($cancelled);
    }
}
