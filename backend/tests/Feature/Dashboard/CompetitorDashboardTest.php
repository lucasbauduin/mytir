<?php

use App\Enums\CompetitionStatus;
use App\Enums\ReminderType;
use App\Models\AgeCategory;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Registration;
use App\Models\Result;
use App\Models\SeasonAgeCategory;
use App\Models\Series;
use App\Models\SportSeason;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->travelTo('2026-12-19 10:00:00');
    $this->me = User::factory()->create(['birth_date' => '1990-05-05', 'sex' => 'M']);
});

function dashSeries(CompetitionStatus $status, string $date, string $start = '09:00', bool $cancelled = false, ?Competition $competition = null, string $discipline = 'Pistolet'): Series
{
    $competition ??= Competition::factory()->status($status)->create(['name' => 'Concours '.$status->value]);
    $link = CompetitionDiscipline::factory()->create([
        'competition_id' => $competition->id,
        'discipline_id' => Discipline::query()->firstOrCreate(['name' => $discipline], ['is_active' => true])->id,
    ]);

    return Series::factory()->create([
        'competition_discipline_id' => $link->id, 'date' => $date, 'start_time' => $start, 'end_time' => date('H:i', strtotime($start) + 5400), 'is_cancelled' => $cancelled,
    ]);
}

function dashRegistration(Series $series, User $user, bool $cancelled = false, ?string $createdAt = null): Registration
{
    $factory = $cancelled ? Registration::factory()->cancelled() : Registration::factory();

    return $factory->create(['series_id' => $series->id, 'user_id' => $user->id, 'created_at' => $createdAt ?? '2026-12-01 08:00:00']);
}

function dashResult(Registration $registration, string $score): void
{
    Result::create(['registration_id' => $registration->id, 'score' => $score, 'created_by' => User::factory()->manager()->create()->id]);
}

it('requires authentication and an active account', function () {
    $this->getJson('/api/v1/me/dashboard')->assertUnauthorized();

    $this->actingAs($this->me);
    $this->me->update(['status' => 'DISABLED']);
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/me/dashboard')->assertUnauthorized();
});

it('returns empty blocks for an account without data and without season', function () {
    $this->actingAs($this->me)->getJson('/api/v1/me/dashboard')->assertOk()
        ->assertExactJson(['data' => [
            'next_competitions' => [], 'registrations' => [], 'registrations_count' => 0,
            'recent_results' => [], 'upcoming_reminders' => [],
            'category' => ['status' => 'not_computed', 'reason' => 'no_season', 'code' => null, 'name' => null, 'season' => null],
        ]]);
});

it('reports the category of the current season', function () {
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create(['name' => 'Saison 2026-2027']);
    SeasonAgeCategory::factory()->create([
        'sport_season_id' => $season->id, 'sex' => 'M', 'code' => 'S1H',
        'age_category_id' => AgeCategory::factory()->create(['name' => 'Senior 1'])->id,
    ]);

    $this->actingAs($this->me)->getJson('/api/v1/me/dashboard')->assertOk()
        ->assertJsonPath('data.category.status', 'computed')
        ->assertJsonPath('data.category.code', 'S1H')
        ->assertJsonPath('data.category.name', 'Senior 1')
        ->assertJsonPath('data.category.season.id', $season->uuid);

    $this->actingAs(User::factory()->create(['birth_date' => null, 'sex' => null]))->getJson('/api/v1/me/dashboard')
        ->assertJsonPath('data.category.status', 'not_computed')
        ->assertJsonPath('data.category.reason', 'missing_data');
});

it('lists exact upcoming competitions and registrations', function () {
    $open = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create(['name' => 'Open']);
    $later = dashSeries(CompetitionStatus::RegistrationsOpen, '2027-01-20', '14:00', competition: $open);
    $first = dashSeries(CompetitionStatus::RegistrationsOpen, '2027-01-10', '09:00', competition: $open, discipline: 'Carabine');
    $published = dashSeries(CompetitionStatus::Published, '2026-12-19', '18:00');
    $closed = dashSeries(CompetitionStatus::RegistrationsClosed, '2026-12-25');
    $laterReg = dashRegistration($later, $this->me);
    $firstReg = dashRegistration($first, $this->me);
    $publishedReg = dashRegistration($published, $this->me);
    dashRegistration($closed, $this->me);

    // Exclus : commencée, annulée (série, inscription), compétition terminée/annulée/brouillon.
    dashRegistration(dashSeries(CompetitionStatus::RegistrationsOpen, '2026-12-19', '09:00'), $this->me);
    dashRegistration(dashSeries(CompetitionStatus::RegistrationsOpen, '2027-02-01', cancelled: true), $this->me);
    dashRegistration(dashSeries(CompetitionStatus::RegistrationsOpen, '2027-02-02'), $this->me, cancelled: true);
    foreach ([CompetitionStatus::Finished, CompetitionStatus::Cancelled, CompetitionStatus::Draft] as $status) {
        dashRegistration(dashSeries($status, '2027-02-03'), $this->me);
    }

    $response = $this->actingAs($this->me)->getJson('/api/v1/me/dashboard')->assertOk();

    $response->assertJsonPath('data.registrations_count', 4)
        ->assertJsonCount(4, 'data.registrations')
        ->assertJsonPath('data.registrations.0.id', $publishedReg->uuid)
        ->assertJsonPath('data.registrations.0.series.start_time', '18:00')
        ->assertJsonPath('data.registrations.3.id', $laterReg->uuid)
        ->assertJsonPath('data.registrations.2.id', $firstReg->uuid)
        ->assertJsonPath('data.registrations.2.series.discipline.name', 'Carabine')
        ->assertJsonCount(3, 'data.next_competitions')
        ->assertJsonPath('data.next_competitions.0.name', 'Concours PUBLISHED')
        ->assertJsonPath('data.next_competitions.2.id', $open->uuid)
        ->assertJsonPath('data.next_competitions.2.series_count', 2)
        ->assertJsonPath('data.next_competitions.2.next_series.date', '2027-01-10')
        ->assertJsonPath('data.next_competitions.2.next_series.start_time', '09:00');
});

it('caps the lists', function () {
    for ($i = 1; $i <= 12; $i++) {
        dashRegistration(dashSeries(CompetitionStatus::RegistrationsOpen, sprintf('2027-03-%02d', $i)), $this->me);
    }

    $this->actingAs($this->me)->getJson('/api/v1/me/dashboard')->assertOk()
        ->assertJsonPath('data.registrations_count', 12)
        ->assertJsonCount(10, 'data.registrations')
        ->assertJsonCount(5, 'data.next_competitions');
});

it('shows the latest five results, kept even when cancelled', function () {
    foreach (range(1, 6) as $i) {
        $status = $i === 6 ? CompetitionStatus::Cancelled : CompetitionStatus::Finished;
        dashResult(dashRegistration(dashSeries($status, sprintf('2026-11-%02d', $i), cancelled: $i === 6), $this->me, cancelled: $i === 6), $i.'.50');
    }
    dashRegistration(dashSeries(CompetitionStatus::Finished, '2026-11-20'), $this->me); // sans résultat

    $response = $this->actingAs($this->me)->getJson('/api/v1/me/dashboard')->assertOk()
        ->assertJsonCount(5, 'data.recent_results')
        ->assertJsonPath('data.recent_results.0.score', '6.50')
        ->assertJsonPath('data.recent_results.0.series.date', '2026-11-06')
        ->assertJsonPath('data.recent_results.0.series.competition.status', 'CANCELLED')
        ->assertJsonPath('data.recent_results.4.score', '2.50');
    expect($response->json('data.recent_results.0.updated_at'))->toBe('2026-12-19T10:00:00+01:00');
});

it('computes upcoming reminders without retroactive or sent ones', function () {
    $series = dashSeries(CompetitionStatus::RegistrationsOpen, '2026-12-22', '09:00');
    dashRegistration($series, $this->me, createdAt: '2026-12-15 08:00:00');
    DB::table('reminder_deliveries')->insert([
        'user_id' => $this->me->id, 'series_id' => $series->id, 'registration_id' => Registration::query()->value('id'),
        'type' => ReminderType::FortyEightHours->value, 'due_at' => '2026-12-20 08:00:00', 'created_at' => now(),
    ]);
    // Inscrit tardivement : J-7 rétroactif exclu, H-48 et veille retenus.
    $late = dashSeries(CompetitionStatus::RegistrationsOpen, '2026-12-28', '08:00');
    dashRegistration($late, $this->me, createdAt: '2026-12-21 09:00:00');

    $reminders = $this->actingAs($this->me)->getJson('/api/v1/me/dashboard')->assertOk()->json('data.upcoming_reminders');

    expect(collect($reminders)->map(fn ($r) => [$r['type'], $r['due_at']])->all())->toBe([
        ['EVENING_BEFORE', '2026-12-21T18:00:00+01:00'],
        ['FORTY_EIGHT_HOURS', '2026-12-26T08:00:00+01:00'],
        ['EVENING_BEFORE', '2026-12-27T18:00:00+01:00'],
    ]);
    expect($reminders[0]['series']['competition']['name'])->toBe('Concours REGISTRATIONS_OPEN');
});

it('never exposes data of another account', function () {
    $other = User::factory()->create();
    $series = dashSeries(CompetitionStatus::RegistrationsOpen, '2027-01-10');
    dashRegistration($series, $other);
    dashResult(dashRegistration(dashSeries(CompetitionStatus::Finished, '2026-11-10'), $other), '99.00');
    $mine = dashRegistration(dashSeries(CompetitionStatus::RegistrationsOpen, '2027-01-11'), $this->me);

    $response = $this->actingAs($this->me)->getJson('/api/v1/me/dashboard')->assertOk()
        ->assertJsonPath('data.registrations_count', 1)
        ->assertJsonPath('data.registrations.0.id', $mine->uuid)
        ->assertJsonCount(0, 'data.recent_results');

    $this->actingAs($other)->getJson('/api/v1/me/dashboard')->assertOk()
        ->assertJsonPath('data.recent_results.0.score', '99.00');

    $raw = $response->getContent();
    expect($raw)->not->toContain($other->email)->not->toContain($other->last_name)->not->toContain('created_by')->not->toContain('"user_id"');
});

it('serves managers their own data only, without manager identities', function () {
    $manager = User::factory()->manager()->create();
    $series = dashSeries(CompetitionStatus::RegistrationsOpen, '2027-01-10');
    dashRegistration($series, $manager);
    dashRegistration($series, $this->me);

    $response = $this->actingAs($manager)->getJson('/api/v1/me/dashboard')->assertOk()
        ->assertJsonPath('data.registrations_count', 1)
        ->assertJsonPath('data.category.reason', 'no_season');

    expect($response->getContent())->not->toContain('competitor')->not->toContain('cancelled_by')->not->toContain('created_by');
});
