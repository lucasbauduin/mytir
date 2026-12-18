<?php

namespace App\Actions\Competition;

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Season\SeasonResolver;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateCompetition
{
    public function __construct(private readonly SeasonResolver $seasons, private readonly AuditTrail $audit) {}

    /**
     * Ordre de verrouillage : saison, stand, disciplines (par id croissant).
     *
     * @param  array{name: string, shooting_range_id: string, start_date: string, end_date: string, description?: string|null, discipline_ids?: list<string>}  $data
     */
    public function __invoke(User $actor, array $data): Competition
    {
        return DB::transaction(function () use ($actor, $data) {
            $season = $this->seasons->forPeriod(Carbon::parse($data['start_date']), Carbon::parse($data['end_date']));
            $season = SportSeason::query()->whereKey($season->id)->lockForUpdate()->firstOrFail();
            $this->seasons->assertAcceptsCompetitions($season);

            $range = ShootingRange::query()->where('uuid', $data['shooting_range_id'])->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['shooting_range_id' => 'Stand introuvable.']);
            $range->assertActive();

            $disciplines = $this->lockDisciplines($data['discipline_ids'] ?? []);
            $disciplines->each->assertActive();

            $competition = new Competition($data);
            $competition->forceFill([
                'shooting_range_id' => $range->id,
                'sport_season_id' => $season->id,
                'status' => CompetitionStatus::Draft,
                'created_by' => $actor->id,
            ])->save();

            foreach ($disciplines as $discipline) {
                CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => $discipline->id]);
            }

            $this->audit->record($actor, 'COMPETITION_CREATED', 'competition', $competition->uuid, 'Création d\'une compétition.', null, [
                'name' => $competition->name,
                'description' => $competition->description,
                'shooting_range_id' => $range->uuid,
                'sport_season_id' => $season->uuid,
                'start_date' => $competition->start_date->toDateString(),
                'end_date' => $competition->end_date->toDateString(),
                'status' => CompetitionStatus::Draft->value,
                'discipline_ids' => $disciplines->pluck('uuid')->sort()->values()->all(),
            ]);

            return $competition;
        });
    }

    /**
     * @param  list<string>  $uuids
     * @return Collection<int, Discipline>
     */
    private function lockDisciplines(array $uuids): Collection
    {
        $disciplines = Discipline::query()->whereIn('uuid', $uuids)->orderBy('id')->lockForUpdate()->get();

        if ($disciplines->count() !== count(array_unique($uuids))) {
            throw ValidationException::withMessages(['discipline_ids' => 'Discipline introuvable.']);
        }

        return $disciplines;
    }
}
