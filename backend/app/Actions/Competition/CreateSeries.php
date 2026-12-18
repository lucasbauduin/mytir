<?php

namespace App\Actions\Competition;

use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Series;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Competition\SeriesRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CreateSeries
{
    public function __construct(private readonly SeriesRules $rules, private readonly AuditTrail $audit) {}

    /**
     * Ordre de verrouillage : compétition puis ses séries (lectures de chevauchement).
     * Le verrou de compétition sérialise toutes les écritures de séries d'une même compétition.
     *
     * @param  array{discipline_id: string, date: string, start_time: string, end_time: string, capacity: int}  $data
     *
     * @throws DomainRuleException
     */
    public function __invoke(User $actor, Competition $target, array $data): Series
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            $competition = Competition::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $this->rules->assertCompetitionAcceptsWrites($competition);

            $link = CompetitionDiscipline::query()
                ->where('competition_id', $competition->id)
                ->whereHas('discipline', fn ($q) => $q->where('uuid', $data['discipline_id']))
                ->first()
                ?? throw new DomainRuleException('Cette discipline n\'est pas associée à la compétition.', 'SERIES_DISCIPLINE_NOT_IN_COMPETITION');

            $date = CarbonImmutable::createFromFormat('Y-m-d', $data['date'])->startOfDay();
            $this->rules->assertTimeRange($data['start_time'], $data['end_time']);
            $this->rules->assertDateWithinCompetition($competition, $date);
            $this->rules->assertNoOverlap($link->id, $date, $data['start_time'], $data['end_time']);

            $series = new Series([
                'competition_discipline_id' => $link->id,
                'date' => $data['date'],
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'capacity' => $data['capacity'],
            ]);
            $series->created_by = $actor->id;
            $series->save();
            $series->refresh();

            $this->audit->record(
                $actor, 'SERIES_CREATED', 'series', $series->uuid, 'Création d\'une série.', null,
                ['competition_id' => $competition->uuid, 'discipline_id' => $data['discipline_id']] + $this->snapshot($series),
            );

            return $series;
        });
    }

    /** @return array<string, mixed> */
    private function snapshot(Series $series): array
    {
        return [
            'date' => $series->date->toDateString(),
            'start_time' => $series->startTime(),
            'end_time' => $series->endTime(),
            'capacity' => $series->capacity,
        ];
    }
}
