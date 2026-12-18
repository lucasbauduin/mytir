<?php

namespace App\Actions\Competition;

use App\Contracts\SeriesRegistrationInspector;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Series;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Competition\SeriesRules;
use Illuminate\Support\Facades\DB;

class DeleteSeries
{
    public function __construct(
        private readonly SeriesRules $rules,
        private readonly SeriesRegistrationInspector $registrations,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Suppression physique, refusée dès qu'une inscription (même annulée) existe.
     * Ordre de verrouillage : compétition, puis série.
     *
     * @throws DomainRuleException
     */
    public function __invoke(User $actor, Series $target): void
    {
        DB::transaction(function () use ($actor, $target) {
            $competition = Competition::query()->whereKey($target->competitionDiscipline->competition_id)->lockForUpdate()->firstOrFail();
            $series = Series::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            $this->rules->assertCompetitionAcceptsWrites($competition);
            if ($this->registrations->hasHistory($series)) {
                throw new DomainRuleException('Une série avec des inscriptions, même annulées, ne peut pas être supprimée.', 'SERIES_HAS_REGISTRATION_HISTORY');
            }

            $snapshot = [
                'date' => $series->date->toDateString(),
                'start_time' => $series->startTime(),
                'end_time' => $series->endTime(),
                'capacity' => $series->capacity,
                'is_cancelled' => $series->is_cancelled,
            ];
            $series->delete();
            $this->audit->record($actor, 'SERIES_DELETED', 'series', $series->uuid, 'Suppression d\'une série sans inscription.', $snapshot, null);
        });
    }
}
