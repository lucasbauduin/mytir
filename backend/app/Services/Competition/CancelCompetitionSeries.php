<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionCancellationHandler;
use App\Enums\RegistrationCancellationReason;
use App\Models\Competition;
use App\Models\Series;
use App\Models\User;
use App\Services\Notification\BusinessNotifier;
use App\Services\Registration\RegistrationCancellation;
use Illuminate\Database\Eloquent\Collection;

/**
 * Annulation d'une compétition : annule ses séries puis leurs inscriptions confirmées (motif COMPETITION_CANCELLED)
 * dans la même transaction (REGLES_METIER §5.4). Ne supprime aucune inscription et ne touche pas aux résultats. Chaque compétiteur touché reçoit un seul message, quel que soit le nombre de ses inscriptions.
 * Ordre de verrouillage : compétition, séries par id, puis inscriptions par id.
 */
class CancelCompetitionSeries implements CompetitionCancellationHandler
{
    public function __construct(private readonly SeriesCancellation $cancellation, private readonly RegistrationCancellation $registrations, private readonly BusinessNotifier $notifier) {}

    public function cancel(User $actor, Competition $competition): void
    {
        $series = Series::query()
            ->whereHas('competitionDiscipline', fn ($q) => $q->where('competition_id', $competition->id))
            ->where('is_cancelled', false)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $cancelled = new Collection;
        foreach ($series as $item) {
            $cancelled = $cancelled->concat($this->registrations->cancelConfirmedOfSeries(
                $item, $actor, RegistrationCancellationReason::CompetitionCancelled, 'Annulation d\'une inscription du fait de l\'annulation de la compétition.',
            ));
            $this->cancellation->cancel($actor, $item, 'Annulation d\'une série du fait de l\'annulation de la compétition.');
        }

        $this->notifier->competitionCancelled($competition, $cancelled);
    }
}
