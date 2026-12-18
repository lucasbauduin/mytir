<?php

namespace App\Actions\Season;

use App\Exceptions\DomainRuleException;
use App\Models\SportSeason;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Season\SeasonOverlapGuard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateSeason
{
    public function __construct(private readonly SeasonOverlapGuard $overlap, private readonly AuditTrail $audit) {}

    /**
     * Nom et état actif modifiables à tout moment ; les dates seulement avant le début de la saison.
     *
     * @param  array<string, mixed>  $data
     */
    public function __invoke(User $actor, SportSeason $target, array $data): SportSeason
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            $this->overlap->lock();
            $season = SportSeason::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            $before = $this->snapshot($season);
            $season->fill($data);

            if ($season->isDirty(['start_date', 'end_date'])) {
                $this->assertDatesEditable($season, $before);
                if ($season->start_date->gt($season->end_date)) {
                    throw ValidationException::withMessages(['end_date' => 'La date de fin doit être postérieure ou égale à la date de début.']);
                }
                $this->overlap->assertNoOverlap($season->start_date, $season->end_date, $season->id);
            }

            if (! $season->isDirty()) {
                return $season;
            }

            $season->save();
            $after = $this->snapshot($season);
            $changed = array_keys(array_diff_assoc($after, $before));

            $this->audit->record(
                $actor, 'SEASON_UPDATED', 'sport_season', $season->uuid, 'Modification d\'une saison.',
                array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)),
            );

            return $season;
        });
    }

    /** @param array<string, mixed> $before */
    private function assertDatesEditable(SportSeason $season, array $before): void
    {
        if (Carbon::parse($before['start_date'])->lte(now()->startOfDay())) {
            throw new DomainRuleException('Les dates d\'une saison commencée ou passée ne sont plus modifiables.', 'SEASON_DATES_LOCKED');
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(SportSeason $season): array
    {
        return [
            'name' => $season->name,
            'start_date' => $season->start_date->toDateString(),
            'end_date' => $season->end_date->toDateString(),
            'is_active' => $season->is_active,
        ];
    }
}
