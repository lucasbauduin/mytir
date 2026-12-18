<?php

namespace App\Actions\Season;

use App\Models\SportSeason;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Season\SeasonOverlapGuard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CreateSeason
{
    public function __construct(private readonly SeasonOverlapGuard $overlap, private readonly AuditTrail $audit) {}

    /** @param array{name: string, start_date: string, end_date: string, is_active?: bool} $data */
    public function __invoke(User $actor, array $data): SportSeason
    {
        return DB::transaction(function () use ($actor, $data) {
            $this->overlap->lock();
            $this->overlap->assertNoOverlap(Carbon::parse($data['start_date']), Carbon::parse($data['end_date']));

            $season = SportSeason::create($data + ['is_active' => true]);

            $this->audit->record($actor, 'SEASON_CREATED', 'sport_season', $season->uuid, 'Création d\'une saison.', null, [
                'name' => $season->name,
                'start_date' => $season->start_date->toDateString(),
                'end_date' => $season->end_date->toDateString(),
                'is_active' => $season->is_active,
            ]);

            return $season;
        });
    }
}
