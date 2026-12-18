<?php

namespace App\Actions\Competition;

use App\Contracts\SeriesRegistrationInspector;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Series;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Competition\SeriesRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class UpdateSeries
{
    public function __construct(
        private readonly SeriesRules $rules,
        private readonly SeriesRegistrationInspector $registrations,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Ordre de verrouillage : compétition, puis série. La discipline d'une série n'est pas modifiable.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DomainRuleException
     */
    public function __invoke(User $actor, Series $target, array $data): Series
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            $link = $target->competitionDiscipline;
            $competition = Competition::query()->whereKey($link->competition_id)->lockForUpdate()->firstOrFail();
            $series = Series::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            $this->rules->assertCompetitionAcceptsWrites($competition);
            if ($series->is_cancelled) {
                throw new DomainRuleException('Une série annulée n\'est plus modifiable.', 'SERIES_CANCELLED_NOT_EDITABLE');
            }

            $before = $this->snapshot($series);
            $after = array_merge($before, array_intersect_key($data, $before));
            $changed = array_keys(array_filter($after, fn ($value, $key) => $value !== $before[$key], ARRAY_FILTER_USE_BOTH));

            if ($changed === []) {
                return $series;
            }

            $scheduleChanged = array_intersect($changed, ['date', 'start_time', 'end_time']) !== [];
            $confirmed = $this->registrations->confirmedCount($series);

            if ($scheduleChanged && $confirmed > 0) {
                throw new DomainRuleException('La date et les horaires d\'une série avec inscriptions confirmées ne sont pas modifiables : annulez-la et créez-en une nouvelle.', 'SERIES_SCHEDULE_LOCKED');
            }
            if ($after['capacity'] < $confirmed) {
                throw new DomainRuleException('La capacité ne peut pas être inférieure au nombre d\'inscriptions confirmées.', 'SERIES_CAPACITY_BELOW_REGISTRATIONS');
            }

            if ($scheduleChanged) {
                $date = CarbonImmutable::createFromFormat('Y-m-d', $after['date'])->startOfDay();
                $this->rules->assertTimeRange($after['start_time'], $after['end_time']);
                $this->rules->assertDateWithinCompetition($competition, $date);
                $this->rules->assertNoOverlap($series->competition_discipline_id, $date, $after['start_time'], $after['end_time'], $series->id);
            }

            $series->fill($after)->save();
            $series->refresh();

            $this->audit->record(
                $actor, 'SERIES_UPDATED', 'series', $series->uuid, 'Modification d\'une série.',
                array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)),
            );

            return $series;
        });
    }

    /** @return array{date: string, start_time: string, end_time: string, capacity: int} */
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
