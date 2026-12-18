<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionHistoryInspector;
use App\Models\Competition;
use App\Models\Series;

/** Une série, même annulée, est une donnée historique : la compétition n'est plus supprimable. */
class CompetitionSeriesHistoryInspector implements CompetitionHistoryInspector
{
    public function hasHistory(Competition $competition): bool
    {
        return Series::query()
            ->whereHas('competitionDiscipline', fn ($q) => $q->where('competition_id', $competition->id))
            ->exists();
    }
}
