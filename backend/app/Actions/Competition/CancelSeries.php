<?php

namespace App\Actions\Competition;

use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Series;
use App\Models\User;
use App\Services\Competition\SeriesCancellation;
use App\Services\Competition\SeriesRules;
use Illuminate\Support\Facades\DB;

class CancelSeries
{
    public function __construct(
        private readonly SeriesRules $rules,
        private readonly SeriesCancellation $cancellation,
    ) {}

    /**
     * Ordre de verrouillage : compétition, puis série.
     *
     * @throws DomainRuleException
     */
    public function __invoke(User $actor, Series $target): Series
    {
        return DB::transaction(function () use ($actor, $target) {
            $competition = Competition::query()->whereKey($target->competitionDiscipline->competition_id)->lockForUpdate()->firstOrFail();
            $series = Series::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            $this->rules->assertCompetitionAcceptsWrites($competition);
            if ($series->is_cancelled) {
                throw new DomainRuleException('Cette série est déjà annulée.', 'SERIES_ALREADY_CANCELLED');
            }

            $this->cancellation->cancel($actor, $series);

            return $series;
        });
    }
}
