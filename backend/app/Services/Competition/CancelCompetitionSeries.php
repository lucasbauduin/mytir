<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionCancellationHandler;
use App\Models\Competition;
use App\Models\Series;
use App\Models\User;

/**
 * Annulation d'une compétition : annule ses séries dans la même transaction (REGLES_METIER §5.4).
 * Ne touche ni aux inscriptions ni aux résultats. Ordre de verrouillage : compétition, puis séries par id.
 */
class CancelCompetitionSeries implements CompetitionCancellationHandler
{
    public function __construct(private readonly SeriesCancellation $cancellation) {}

    public function cancel(User $actor, Competition $competition): void
    {
        $series = Series::query()
            ->whereHas('competitionDiscipline', fn ($q) => $q->where('competition_id', $competition->id))
            ->where('is_cancelled', false)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($series as $item) {
            $this->cancellation->cancel($actor, $item, 'Annulation d\'une série du fait de l\'annulation de la compétition.');
        }
    }
}
