<?php

use App\Enums\AttendanceStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Registration;
use App\Models\Series;
use App\Models\SportSeason;
use App\Models\User;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->travelTo('2026-12-19 10:00:00');
    $this->manager = User::factory()->manager()->create();
});

function statsSeries(Competition $competition, int $capacity, bool $cancelled = false): Series
{
    return Series::factory()->create([
        'competition_discipline_id' => CompetitionDiscipline::factory()->create(['competition_id' => $competition->id])->id,
        'capacity' => $capacity,
        'is_cancelled' => $cancelled,
    ]);
}

function statsRegistration(Series $series, User $user, string $attendance = 'NOT_RECORDED', ?Registration $replaces = null): Registration
{
    return Registration::factory()->create([
        'series_id' => $series->id, 'user_id' => $user->id,
        'attendance_status' => AttendanceStatus::from($attendance),
        'previous_registration_id' => $replaces?->id,
    ]);
}

function statsCancelled(Series $series, User $user): Registration
{
    return Registration::factory()->cancelled()->create(['series_id' => $series->id, 'user_id' => $user->id]);
}

/** Saison courante (2026-2027) et saison passée avec un jeu de données aux valeurs connues. */
function buildStatsDataset(): array
{
    $current = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create(['name' => 'Saison 2026-2027']);
    $past = SportSeason::factory()->between('2025-09-01', '2026-08-31')->create(['name' => 'Saison 2025-2026']);
    [$u1, $u2, $u3, $u4] = User::factory()->count(4)->create()->all();
    User::factory()->disabled()->create();
    User::factory()->invited()->create();

    $open = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create(['sport_season_id' => $current->id]);
    $finished = Competition::factory()->status(CompetitionStatus::Finished)->create(['sport_season_id' => $current->id]);
    $cancelledCompetition = Competition::factory()->status(CompetitionStatus::Cancelled)->create(['sport_season_id' => $current->id]);
    $draft = Competition::factory()->status(CompetitionStatus::Draft)->create(['sport_season_id' => $current->id]);
    statsSeries($draft, 20);
    statsSeries($cancelledCompetition, 20, cancelled: true);

    $s1 = statsSeries($open, 4);
    $s2 = statsSeries($open, 10);
    $s3 = statsSeries($open, 5, cancelled: true);
    $s4 = statsSeries($finished, 2);

    statsRegistration($s1, $u1, 'PRESENT');
    statsRegistration($s1, $u2, 'ABSENT');
    statsRegistration($s1, $u3);
    statsRegistration($s2, $u1, 'PRESENT');
    statsCancelled($s2, $u3);
    statsCancelled($s3, $u3);
    $replaced = statsCancelled($s2, $u4);
    statsRegistration($s4, $u2, 'PRESENT');
    statsRegistration($s4, $u4, 'NOT_RECORDED', $replaced);

    $old = Competition::factory()->status(CompetitionStatus::Finished)->create(['sport_season_id' => $past->id]);
    $p1 = statsSeries($old, 5);
    statsRegistration($p1, $u1, 'PRESENT');
    statsRegistration($p1, $u2, 'PRESENT');

    return [$current, $past];
}

it('restricts statistics to sports management', function () {
    $this->getJson('/api/v1/stats')->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson('/api/v1/stats')->assertForbidden();
    $this->actingAs($this->manager)->getJson('/api/v1/stats')->assertOk();
});

it('computes exact indicators for the current season by default', function () {
    [$current] = buildStatsDataset();

    $this->actingAs($this->manager)->getJson('/api/v1/stats')->assertOk()
        ->assertJsonPath('data.season.id', $current->uuid)
        ->assertJsonPath('data.competitors', ['active' => 4, 'disabled' => 1])
        ->assertJsonPath('data.competitions', ['organized' => 2, 'cancelled' => 1])
        ->assertJsonPath('data.participations', ['total' => 3, 'distinct_competitors' => 2])
        ->assertJsonPath('data.registrations', ['confirmed' => 6, 'cancelled' => 2, 'total' => 8])
        ->assertJsonPath('data.fill_rate', ['average_percent' => 61.7, 'series_count' => 3])
        ->assertJsonCount(2, 'data.seasons_activity')
        ->assertJsonPath('data.seasons_activity.0.season.name', 'Saison 2026-2027')
        ->assertJsonPath('data.seasons_activity.0.competitions', 2)
        ->assertJsonPath('data.seasons_activity.0.registrations', 8)
        ->assertJsonPath('data.seasons_activity.0.participations', 3)
        ->assertJsonPath('data.seasons_activity.1.season.name', 'Saison 2025-2026')
        ->assertJsonPath('data.seasons_activity.1.competitions', 1)
        ->assertJsonPath('data.seasons_activity.1.registrations', 2)
        ->assertJsonPath('data.seasons_activity.1.participations', 2);
});

it('filters by season while keeping the competitor snapshot and the activity list', function () {
    [, $past] = buildStatsDataset();

    $this->actingAs($this->manager)->getJson('/api/v1/stats?season='.$past->uuid)->assertOk()
        ->assertJsonPath('data.season.id', $past->uuid)
        ->assertJsonPath('data.competitors', ['active' => 4, 'disabled' => 1])
        ->assertJsonPath('data.competitions', ['organized' => 1, 'cancelled' => 0])
        ->assertJsonPath('data.participations', ['total' => 2, 'distinct_competitors' => 2])
        ->assertJsonPath('data.registrations', ['confirmed' => 2, 'cancelled' => 0, 'total' => 2])
        ->assertJsonPath('data.fill_rate', ['average_percent' => 40, 'series_count' => 1])
        ->assertJsonCount(2, 'data.seasons_activity');
});

it('returns zeros and a null fill rate for a season without data', function () {
    buildStatsDataset();
    $empty = SportSeason::factory()->between('2030-09-01', '2031-08-31')->inactive()->create();

    $this->actingAs($this->manager)->getJson('/api/v1/stats?season='.$empty->uuid)->assertOk()
        ->assertJsonPath('data.season.is_active', false)
        ->assertJsonPath('data.competitions', ['organized' => 0, 'cancelled' => 0])
        ->assertJsonPath('data.participations', ['total' => 0, 'distinct_competitors' => 0])
        ->assertJsonPath('data.registrations', ['confirmed' => 0, 'cancelled' => 0, 'total' => 0])
        ->assertJsonPath('data.fill_rate', ['average_percent' => null, 'series_count' => 0]);
});

it('excludes seasons without eligible series from the fill rate', function () {
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    statsSeries(Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create(['sport_season_id' => $season->id]), 5, cancelled: true);

    $this->actingAs($this->manager)->getJson('/api/v1/stats')->assertOk()
        ->assertJsonPath('data.competitions.organized', 1)
        ->assertJsonPath('data.fill_rate', ['average_percent' => null, 'series_count' => 0]);
});

it('answers with a null season when no season covers today', function () {
    buildStatsDataset();
    $this->travelTo('2040-01-01 10:00:00');

    $this->actingAs($this->manager)->getJson('/api/v1/stats')->assertOk()
        ->assertJsonPath('data.season', null)
        ->assertJsonPath('data.competitors', ['active' => 4, 'disabled' => 1])
        ->assertJsonPath('data.registrations.total', 0)
        ->assertJsonPath('data.fill_rate.average_percent', null)
        ->assertJsonCount(2, 'data.seasons_activity');
});

it('rejects an unknown season', function () {
    $this->actingAs($this->manager)->getJson('/api/v1/stats?season=00000000-0000-7000-8000-000000000000')
        ->assertUnprocessable()->assertJsonValidationErrors(['season']);
});

it('exposes totals only, without personal data', function () {
    buildStatsDataset();
    $json = $this->actingAs($this->manager)->getJson('/api/v1/stats')->assertOk()->getContent();

    foreach (User::all() as $user) {
        expect($json)->not->toContain($user->email)->not->toContain((string) $user->uuid);
    }
});
