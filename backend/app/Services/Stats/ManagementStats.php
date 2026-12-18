<?php

namespace App\Services\Stats;

use App\Enums\AttendanceStatus;
use App\Enums\CompetitionStatus;
use App\Enums\RegistrationStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\SportSeason;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs de la gestion sportive (REGLES_METIER §14) : agrégats SQL, totaux uniquement.
 * Une inscription remplacée lors d'un changement de série (annulée avec successeur) n'est comptée nulle part.
 */
class ManagementStats
{
    /** @return array<string, mixed> */
    public function forSeason(?SportSeason $season): array
    {
        return [
            'season' => $season,
            'competitors' => $this->competitors(),
            'competitions' => $season ? $this->competitions($season) : ['organized' => 0, 'cancelled' => 0],
            'participations' => $season ? $this->participations($season) : ['total' => 0, 'distinct_competitors' => 0],
            'registrations' => $season ? $this->registrations($season) : ['confirmed' => 0, 'cancelled' => 0, 'total' => 0],
            'fill_rate' => $season ? $this->fillRate($season) : ['average_percent' => null, 'series_count' => 0],
            'seasons_activity' => $this->activity(),
        ];
    }

    /** @return array{active: int, disabled: int} */
    private function competitors(): array
    {
        $rows = DB::table('users')->where('role', Role::Competitor->value)
            ->whereIn('status', [UserStatus::Active->value, UserStatus::Disabled->value])
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'active' => (int) ($rows[UserStatus::Active->value] ?? 0),
            'disabled' => (int) ($rows[UserStatus::Disabled->value] ?? 0),
        ];
    }

    /** @return array{organized: int, cancelled: int} */
    private function competitions(SportSeason $season): array
    {
        $rows = DB::table('competitions')->where('sport_season_id', $season->id)
            ->where('status', '!=', CompetitionStatus::Draft->value)
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $cancelled = (int) ($rows[CompetitionStatus::Cancelled->value] ?? 0);

        return ['organized' => (int) $rows->sum() - $cancelled, 'cancelled' => $cancelled];
    }

    /** @return array{total: int, distinct_competitors: int} */
    private function participations(SportSeason $season): array
    {
        $row = $this->present($this->registrationsBase()->where('competitions.sport_season_id', $season->id))
            ->selectRaw('COUNT(*) as total, COUNT(DISTINCT registrations.user_id) as competitors')->first();

        return ['total' => (int) $row->total, 'distinct_competitors' => (int) $row->competitors];
    }

    /** @return array{confirmed: int, cancelled: int, total: int} */
    private function registrations(SportSeason $season): array
    {
        $rows = $this->countable($this->registrationsBase()->where('competitions.sport_season_id', $season->id))
            ->selectRaw('registrations.status as status, COUNT(*) as total')->groupBy('registrations.status')->pluck('total', 'status');
        $confirmed = (int) ($rows[RegistrationStatus::Confirmed->value] ?? 0);
        $cancelled = (int) ($rows[RegistrationStatus::Cancelled->value] ?? 0);

        return ['confirmed' => $confirmed, 'cancelled' => $cancelled, 'total' => $confirmed + $cancelled];
    }

    /**
     * Moyenne simple des ratios inscrits/capacité, en pourcentage, sur les séries non annulées
     * des compétitions organisées (hors brouillon et annulées).
     *
     * @return array{average_percent: float|null, series_count: int}
     */
    private function fillRate(SportSeason $season): array
    {
        $perSeries = DB::table('series')
            ->join('competition_disciplines', 'competition_disciplines.id', '=', 'series.competition_discipline_id')
            ->join('competitions', 'competitions.id', '=', 'competition_disciplines.competition_id')
            ->where('competitions.sport_season_id', $season->id)
            ->whereNotIn('competitions.status', [CompetitionStatus::Draft->value, CompetitionStatus::Cancelled->value])
            ->where('series.is_cancelled', false)
            ->where('series.capacity', '>', 0)
            ->selectRaw('series.capacity as capacity, (SELECT COUNT(*) FROM registrations r WHERE r.series_id = series.id AND r.status = ?) as enrolled', [RegistrationStatus::Confirmed->value]);

        $row = DB::query()->fromSub($perSeries, 'per_series')
            ->selectRaw('COUNT(*) as series_count, AVG(enrolled / capacity) * 100 as average')->first();
        $count = (int) $row->series_count;

        return [
            'average_percent' => $count > 0 ? round((float) $row->average, 1) : null,
            'series_count' => $count,
        ];
    }

    /** @return list<array{season: SportSeason, competitions: int, registrations: int, participations: int}> */
    private function activity(): array
    {
        $competitions = DB::table('competitions')
            ->whereNotIn('status', [CompetitionStatus::Draft->value, CompetitionStatus::Cancelled->value])
            ->selectRaw('sport_season_id, COUNT(*) as total')->groupBy('sport_season_id')->pluck('total', 'sport_season_id');

        $registrations = $this->countable($this->registrationsBase())
            ->selectRaw('competitions.sport_season_id as season_id, COUNT(*) as total')->groupBy('competitions.sport_season_id')->pluck('total', 'season_id');

        $participations = $this->present($this->registrationsBase())
            ->selectRaw('competitions.sport_season_id as season_id, COUNT(*) as total')->groupBy('competitions.sport_season_id')->pluck('total', 'season_id');

        return SportSeason::query()->orderByDesc('start_date')->orderBy('id')->get()->map(fn (SportSeason $season) => [
            'season' => $season,
            'competitions' => (int) ($competitions[$season->id] ?? 0),
            'registrations' => (int) ($registrations[$season->id] ?? 0),
            'participations' => (int) ($participations[$season->id] ?? 0),
        ])->all();
    }

    private function registrationsBase(): Builder
    {
        return DB::table('registrations')
            ->join('series', 'series.id', '=', 'registrations.series_id')
            ->join('competition_disciplines', 'competition_disciplines.id', '=', 'series.competition_discipline_id')
            ->join('competitions', 'competitions.id', '=', 'competition_disciplines.competition_id');
    }

    /** Présences confirmées. */
    private function present(Builder $query): Builder
    {
        return $query->where('registrations.status', RegistrationStatus::Confirmed->value)
            ->where('registrations.attendance_status', AttendanceStatus::Present->value);
    }

    /** Exclut les inscriptions remplacées lors d'un changement de série. */
    private function countable(Builder $query): Builder
    {
        return $query->whereNotExists(fn (Builder $sub) => $sub->selectRaw('1')->from('registrations as successors')
            ->whereColumn('successors.previous_registration_id', 'registrations.id'));
    }
}
