<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionCancellationHandler;
use App\Enums\RegistrationCancellationReason;
use App\Models\Competition;
use App\Models\Series;
use App\Models\User;
use App\Services\Registration\RegistrationCancellation;

/**
 * Annulation d'une compétition : annule ses séries puis leurs inscriptions confirmées (motif COMPETITION_CANCELLED)
 * dans la même transaction (REGLES_METIER §5.4). Ne supprime aucune inscription et ne touche pas aux résultats.
 * Ordre de verrouillage : compétition, séries par id, puis inscriptions par id.
 */
class CancelCompetitionSeries implements CompetitionCancellationHandler
{
    public function __construct(private readonly SeriesCancellation $cancellation, private readonly RegistrationCancellation $registrations) {}

    public function cancel(User $actor, Competition $competition): void
    {
        $series = Series::query()
            ->whereHas('competitionDiscipline', fn ($q) => $q->where('competition_id', $competition->id))
            ->where('is_cancelled', false)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($series as $item) {
            $this->registrations->cancelConfirmedOfSeries(
                $item, $actor, RegistrationCancellationReason::CompetitionCancelled, 'Annulation d\'une inscription du fait de l\'annulation de la compétition.',
            );
            $this->cancellation->cancel($actor, $item, 'Annulation d\'une série du fait de l\'annulation de la compétition.');
        }
    }
}
