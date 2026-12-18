<?php

namespace App\Services\Competition;

use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Series;
use Carbon\CarbonInterface;

/** Contrôles des séries, REGLES_METIER §6 et §6.2. À appeler dans une transaction, compétition verrouillée. */
class SeriesRules
{
    /** @throws DomainRuleException */
    public function assertCompetitionAcceptsWrites(Competition $competition): void
    {
        if ($competition->status->isFinal()) {
            throw new DomainRuleException('Une série ne peut être créée ou modifiée dans une compétition terminée ou annulée.', 'SERIES_COMPETITION_CLOSED');
        }
    }

    /** @throws DomainRuleException */
    public function assertTimeRange(string $start, string $end): void
    {
        if ($start >= $end) {
            throw new DomainRuleException('L\'heure de fin doit être strictement postérieure à l\'heure de début.', 'SERIES_TIME_RANGE_INVALID');
        }
    }

    /** @throws DomainRuleException */
    public function assertDateWithinCompetition(Competition $competition, CarbonInterface $date): void
    {
        if ($date->toDateString() < $competition->start_date->toDateString() || $date->toDateString() > $competition->end_date->toDateString()) {
            throw new DomainRuleException('La date de la série doit être comprise dans les dates de la compétition.', 'SERIES_DATE_OUTSIDE_COMPETITION');
        }
    }

    /**
     * Deux séries de la même discipline et compétition ne se chevauchent pas ; des séries consécutives
     * (fin = début) sont admises et les séries annulées sont ignorées.
     *
     * @throws DomainRuleException
     */
    public function assertNoOverlap(int $competitionDisciplineId, CarbonInterface $date, string $start, string $end, ?int $ignoreSeriesId = null): void
    {
        $overlaps = Series::query()
            ->where('competition_discipline_id', $competitionDisciplineId)
            ->where('is_cancelled', false)
            ->whereDate('date', $date->toDateString())
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->when($ignoreSeriesId !== null, fn ($q) => $q->where('id', '!=', $ignoreSeriesId))
            ->exists();

        if ($overlaps) {
            throw new DomainRuleException('Cette série chevauche une autre série de la même discipline.', 'SERIES_OVERLAP');
        }
    }
}
