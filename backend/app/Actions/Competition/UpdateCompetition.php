<?php

namespace App\Actions\Competition;

use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Series;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Competition\CompetitionEditRules;
use App\Services\Season\SeasonResolver;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateCompetition
{
    public function __construct(
        private readonly SeasonResolver $seasons,
        private readonly CompetitionEditRules $rules,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Ordre de verrouillage : compétition, saison, stand, disciplines (par id croissant).
     * Le statut n'est jamais modifié ici (lot B).
     *
     * @param  array<string, mixed>  $data
     */
    public function __invoke(User $actor, Competition $target, array $data): Competition
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            $competition = Competition::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $currentRange = $competition->shootingRange;
            $currentDisciplineIds = $competition->competitionDisciplines()->pluck('discipline_id')->all();

            $before = $this->snapshot($competition, $currentRange->uuid, $this->uuidsOf($currentDisciplineIds));
            $competition->fill(array_intersect_key($data, array_flip(['name', 'description', 'start_date', 'end_date'])));

            $datesChanged = $competition->isDirty(['start_date', 'end_date']);
            $rangeUuid = $data['shooting_range_id'] ?? $currentRange->uuid;
            $rangeChanged = $rangeUuid !== $currentRange->uuid;
            $requested = isset($data['discipline_ids']) ? $this->idsOf($data['discipline_ids']) : null;
            $added = $requested === null ? [] : array_values(array_diff($requested, $currentDisciplineIds));
            $removed = $requested === null ? [] : array_values(array_diff($currentDisciplineIds, $requested));
            $disciplinesChanged = $added !== [] || $removed !== [];

            if (! $competition->isDirty() && ! $rangeChanged && ! $disciplinesChanged) {
                return $competition;
            }

            $this->rules->assertDescriptiveEditable($competition);
            $datesChanged && $this->rules->assertDatesEditable($competition);
            $disciplinesChanged && $this->rules->assertDisciplinesEditable($competition);

            if ($datesChanged) {
                $outside = Series::query()->where('is_cancelled', false)
                    ->whereHas('competitionDiscipline', fn ($q) => $q->where('competition_id', $competition->id))
                    ->where(fn ($q) => $q->whereDate('date', '<', $competition->start_date->toDateString())->orWhereDate('date', '>', $competition->end_date->toDateString()))
                    ->exists();
                if ($outside) {
                    throw new DomainRuleException('Les nouvelles dates excluent des séries existantes : modifiez ou annulez-les d\'abord.', 'COMPETITION_DATES_EXCLUDE_SERIES');
                }

                $season = $this->seasons->forPeriod($competition->start_date, $competition->end_date);
                $season = SportSeason::query()->whereKey($season->id)->lockForUpdate()->firstOrFail();
                if ($season->id !== $competition->sport_season_id) {
                    $this->seasons->assertAcceptsCompetitions($season);
                    $competition->sport_season_id = $season->id;
                }
            }

            if ($rangeChanged) {
                $range = ShootingRange::query()->where('uuid', $rangeUuid)->lockForUpdate()->first()
                    ?? throw ValidationException::withMessages(['shooting_range_id' => 'Stand introuvable.']);
                $range->assertActive();
                $competition->shooting_range_id = $range->id;
            }

            if ($disciplinesChanged) {
                $this->applyDisciplines($competition, $added, $removed);
            }

            $competition->save();
            $competition->load('shootingRange', 'season');

            $after = $this->snapshot($competition, $competition->shootingRange->uuid, $this->uuidsOf($requested ?? $currentDisciplineIds));
            $changed = array_keys(array_filter($after, fn ($value, $key) => $value !== $before[$key], ARRAY_FILTER_USE_BOTH));

            $this->audit->record(
                $actor, 'COMPETITION_UPDATED', 'competition', $competition->uuid, 'Modification d\'une compétition.',
                array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)),
            );

            return $competition;
        });
    }

    /**
     * @param  list<int>  $added
     * @param  list<int>  $removed
     */
    private function applyDisciplines(Competition $competition, array $added, array $removed): void
    {
        $locked = Discipline::query()->whereIn('id', [...$added, ...$removed])->orderBy('id')->lockForUpdate()->get();
        $locked->whereIn('id', $added)->each->assertActive();

        if ($removed !== []) {
            // Toute série (annulée ou non) bloque aussi la clé étrangère : l'historique est conservé.
            $hasSeries = Series::query()->whereHas('competitionDiscipline', fn ($q) => $q
                ->where('competition_id', $competition->id)->whereIn('discipline_id', $removed))->exists();
            if ($hasSeries) {
                throw new DomainRuleException('Cette discipline ne peut pas être retirée : des séries y sont rattachées.', 'COMPETITION_DISCIPLINE_HAS_SERIES');
            }

            CompetitionDiscipline::query()->where('competition_id', $competition->id)->whereIn('discipline_id', $removed)->delete();
        }

        foreach ($added as $disciplineId) {
            CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => $disciplineId]);
        }
    }

    /**
     * @param  list<string>  $uuids
     * @return list<int>
     */
    private function idsOf(array $uuids): array
    {
        $uuids = array_values(array_unique($uuids));
        $ids = Discipline::query()->whereIn('uuid', $uuids)->pluck('id')->all();

        if (count($ids) !== count($uuids)) {
            throw ValidationException::withMessages(['discipline_ids' => 'Discipline introuvable.']);
        }

        return $ids;
    }

    /**
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function uuidsOf(array $ids): array
    {
        /** @var Collection<int, Discipline> $disciplines */
        $disciplines = Discipline::query()->whereIn('id', $ids)->get();

        return $disciplines->pluck('uuid')->sort()->values()->all();
    }

    /**
     * @param  list<string>  $disciplineUuids
     * @return array<string, mixed>
     */
    private function snapshot(Competition $competition, string $rangeUuid, array $disciplineUuids): array
    {
        return [
            'name' => $competition->name,
            'description' => $competition->description,
            'shooting_range_id' => $rangeUuid,
            'start_date' => $competition->start_date->toDateString(),
            'end_date' => $competition->end_date->toDateString(),
            'discipline_ids' => $disciplineUuids,
        ];
    }
}
