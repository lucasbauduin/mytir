<?php

namespace App\Services\Season;

use App\Exceptions\DomainRuleException;
use App\Models\SportSeason;
use Carbon\CarbonInterface;

class SeasonResolver
{
    /** Saison contenant la date (bornes inclusives), active ou non. */
    public function forDate(CarbonInterface $date): ?SportSeason
    {
        $day = $date->toDateString();

        return SportSeason::query()->where('start_date', '<=', $day)->where('end_date', '>=', $day)->first();
    }

    /**
     * Saison unique contenant intégralement la période.
     *
     * @throws DomainRuleException
     */
    public function forPeriod(CarbonInterface $start, CarbonInterface $end): SportSeason
    {
        if ($start->gt($end)) {
            throw new DomainRuleException('La date de fin précède la date de début.', 'PERIOD_INVALID');
        }

        $first = $this->forDate($start);
        $last = $this->forDate($end);

        if ($first !== null && $last !== null && ! $first->is($last)) {
            throw new DomainRuleException('La période est à cheval sur deux saisons.', 'PERIOD_SPANS_SEASONS');
        }

        if ($first === null || $last === null) {
            throw new DomainRuleException('La période n\'est pas entièrement comprise dans une saison.', 'PERIOD_NOT_IN_SEASON');
        }

        return $first;
    }

    /**
     * Une saison inactive reste consultable mais n'accepte plus de nouvelle compétition.
     *
     * @throws DomainRuleException
     */
    public function assertAcceptsCompetitions(SportSeason $season): void
    {
        if (! $season->is_active) {
            throw new DomainRuleException('Cette saison est inactive : aucune nouvelle compétition n\'est acceptée.', 'SEASON_INACTIVE');
        }
    }
}
