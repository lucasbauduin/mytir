<?php

namespace App\Services\Dashboard;

use App\Enums\RegistrationStatus;
use App\Enums\ReminderType;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\User;
use App\Services\Reminder\ReminderEligibility;
use App\Services\Reminder\ReminderSchedule;
use App\Services\Season\AgeCategoryCalculator;
use App\Services\Season\AgeCategoryResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tableau de bord personnel (REGLES_METIER §11) : uniquement les données du compte fourni.
 * « À venir » = inscription confirmée, série non annulée et non commencée, compétition publiée, ouverte ou close
 * (mêmes statuts que les rappels). Les résultats restent affichés quoi qu'il advienne de l'inscription (§8.2).
 */
class CompetitorDashboard
{
    public const COMPETITIONS_LIMIT = 5;

    public const REGISTRATIONS_LIMIT = 10;

    public const RESULTS_LIMIT = 5;

    public const REMINDERS_LIMIT = 5;

    private const RELATIONS = ['series.competitionDiscipline.competition', 'series.competitionDiscipline.discipline'];

    public function __construct(
        private readonly AgeCategoryCalculator $categories,
        private readonly ReminderSchedule $schedule,
    ) {}

    /**
     * @return array{
     *     next_competitions: Collection<int, array{competition: Competition, first: Registration, series_count: int}>,
     *     registrations: Collection<int, Registration>,
     *     registrations_count: int,
     *     recent_results: Collection<int, Registration>,
     *     category: AgeCategoryResult,
     *     upcoming_reminders: Collection<int, array{type: ReminderType, due_at: CarbonImmutable, registration: Registration}>
     * }
     */
    public function forUser(User $user): array
    {
        $upcoming = $this->upcomingRegistrations($user);

        return [
            'next_competitions' => $upcoming->groupBy(fn (Registration $r) => $r->series->competitionDiscipline->competition_id)
                ->map(fn (Collection $group) => [
                    'competition' => $group->first()->series->competitionDiscipline->competition,
                    'first' => $group->first(),
                    'series_count' => $group->count(),
                ])->values()->take(self::COMPETITIONS_LIMIT),
            'registrations' => $upcoming->take(self::REGISTRATIONS_LIMIT)->values(),
            'registrations_count' => $upcoming->count(),
            'recent_results' => $this->recentResults($user),
            'category' => $this->categories->forUser($user),
            'upcoming_reminders' => $this->upcomingReminders($user, $upcoming),
        ];
    }

    /** @return Collection<int, Registration> triées par début de série croissant */
    private function upcomingRegistrations(User $user): Collection
    {
        $now = CarbonImmutable::now(config('app.timezone'));

        return Registration::query()->with(self::RELATIONS)
            ->where('registrations.user_id', $user->id)
            ->where('registrations.status', RegistrationStatus::Confirmed->value)
            ->join('series', 'series.id', '=', 'registrations.series_id')
            ->where('series.is_cancelled', false)
            ->where(fn (Builder $q) => $q->where('series.date', '>', $now->toDateString())
                ->orWhere(fn (Builder $q) => $q->where('series.date', $now->toDateString())->where('series.start_time', '>', $now->format('H:i:s'))))
            ->whereHas('series.competitionDiscipline.competition', fn (Builder $q) => $q->whereIn('status', array_map(fn ($s) => $s->value, ReminderEligibility::COMPETITION_STATUSES)))
            ->select('registrations.*')
            ->orderBy('series.date')->orderBy('series.start_time')->orderBy('registrations.id')
            ->get();
    }

    /** @return Collection<int, Registration> */
    private function recentResults(User $user): Collection
    {
        return Registration::query()->with([...self::RELATIONS, 'result'])
            ->where('registrations.user_id', $user->id)
            ->whereHas('result')
            ->join('series', 'series.id', '=', 'registrations.series_id')
            ->select('registrations.*')
            ->orderByDesc('series.date')->orderByDesc('series.start_time')->orderByDesc('registrations.id')
            ->limit(self::RESULTS_LIMIT)
            ->get();
    }

    /**
     * Échéances futures non encore envoyées, sans rappel rétroactif (§10).
     *
     * @param  Collection<int, Registration>  $upcoming
     * @return Collection<int, array{type: ReminderType, due_at: CarbonImmutable, registration: Registration}>
     */
    private function upcomingReminders(User $user, Collection $upcoming): Collection
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        $sent = DB::table('reminder_deliveries')->where('user_id', $user->id)
            ->whereIn('series_id', $upcoming->pluck('series_id'))
            ->get(['series_id', 'type'])->map(fn ($row) => $row->series_id.'|'.$row->type)->flip();

        return $upcoming->flatMap(fn (Registration $registration) => collect(ReminderType::cases())
            ->map(fn (ReminderType $type) => [
                'type' => $type,
                'due_at' => $this->schedule->dueAt($registration->series, $type),
                'registration' => $registration,
            ])
            ->filter(fn (array $r) => $r['due_at']->greaterThan($now)
                && $r['due_at']->greaterThanOrEqualTo($registration->created_at)
                && ! $sent->has($registration->series_id.'|'.$r['type']->value)))
            ->sortBy(fn (array $r) => $r['due_at']->getTimestamp())
            ->values()->take(self::REMINDERS_LIMIT);
    }
}
