<?php

use App\Contracts\RegistrationResultInspector;
use App\Enums\CompetitionStatus;
use App\Enums\RegistrationStatus;
use App\Models\AuditLog;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Registration;
use App\Models\Series;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $this->setup = function (CompetitionStatus $s = CompetitionStatus::RegistrationsClosed, array $series = []) use ($season) {
        $competition = Competition::factory()->status($s)->create([
            'shooting_range_id' => ShootingRange::factory()->create()->id, 'sport_season_id' => $season->id,
            'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
        ]);
        $link = CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => Discipline::factory()->create()->id]);

        return Series::factory()->create(array_merge([
            'competition_discipline_id' => $link->id, 'created_by' => $this->manager->id,
            'date' => '2027-03-06', 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 5,
        ], $series));
    };
    $this->reg = fn (Series $s, ?User $u = null, array $a = []) => Registration::factory()->create(array_merge(['user_id' => ($u ?? $this->competitor)->id, 'series_id' => $s->id], $a));
    $this->mark = fn (User $actor, Registration $r, string $v) => $this->actingAs($actor)->patchJson("/api/v1/registrations/{$r->uuid}/attendance", ['attendance_status' => $v]);
});

it('records attendance and audits old and new values', function () {
    $r = ($this->reg)(($this->setup)());

    ($this->mark)($this->manager, $r, 'PRESENT')->assertOk()->assertJsonPath('data.attendance_status', 'PRESENT');
    ($this->mark)($this->manager, $r, 'ABSENT')->assertOk();
    ($this->mark)($this->manager, $r, 'NOT_RECORDED')->assertOk();

    $logs = AuditLog::where('action', 'ATTENDANCE_UPDATED')->orderBy('id')->get();
    expect($logs)->toHaveCount(3)
        ->and($logs[0]->old_values)->toBe(['attendance_status' => 'NOT_RECORDED'])
        ->and($logs[1]->old_values['attendance_status'])->toBe('PRESENT')
        ->and($logs[1]->new_values['attendance_status'])->toBe('ABSENT')
        ->and($logs[0]->actor_id)->toBe($this->manager->id)
        ->and($logs[0]->entity_id)->toBe($r->uuid);
});

it('is a no-op without audit when the value is unchanged', function () {
    $r = ($this->reg)(($this->setup)());
    ($this->mark)($this->manager, $r, 'NOT_RECORDED')->assertOk();
    expect(AuditLog::where('action', 'ATTENDANCE_UPDATED')->count())->toBe(0);
});

it('forbids competitors and guests, and validates the value', function () {
    $r = ($this->reg)(($this->setup)());
    ($this->mark)($this->competitor, $r, 'PRESENT')->assertForbidden();
    ($this->mark)($this->manager, $r, 'MAYBE')->assertUnprocessable()->assertJsonMissingPath('code');
    expect($r->refresh()->attendance_status->value)->toBe('NOT_RECORDED');
});

it('requires authentication', function () {
    $r = ($this->reg)(($this->setup)());
    $this->patchJson("/api/v1/registrations/{$r->uuid}/attendance", ['attendance_status' => 'PRESENT'])->assertUnauthorized();
});

it('rejects attendance outside REGISTRATIONS_CLOSED', function (CompetitionStatus $status, string $code) {
    $r = ($this->reg)(($this->setup)($status));
    ($this->mark)($this->manager, $r, 'PRESENT')->assertUnprocessable()->assertJsonPath('code', $code);
    expect($r->refresh()->attendance_status->value)->toBe('NOT_RECORDED');
})->with([
    'open' => [CompetitionStatus::RegistrationsOpen, 'ATTENDANCE_NOT_OPEN'],
    'published' => [CompetitionStatus::Published, 'ATTENDANCE_NOT_OPEN'],
    'finished' => [CompetitionStatus::Finished, 'ATTENDANCE_COMPETITION_FINISHED'],
    'cancelled' => [CompetitionStatus::Cancelled, 'ATTENDANCE_COMPETITION_CANCELLED'],
]);

it('rejects attendance on a cancelled series or a cancelled registration', function () {
    $cancelledSeries = ($this->setup)(CompetitionStatus::RegistrationsClosed, ['is_cancelled' => true]);
    ($this->mark)($this->manager, ($this->reg)($cancelledSeries), 'PRESENT')->assertUnprocessable()->assertJsonPath('code', 'ATTENDANCE_SERIES_CANCELLED');

    $r = ($this->reg)(($this->setup)(), null, ['status' => RegistrationStatus::Cancelled]);
    ($this->mark)($this->manager, $r, 'PRESENT')->assertUnprocessable()->assertJsonPath('code', 'ATTENDANCE_REGISTRATION_CANCELLED');
});

it('refuses to leave PRESENT when a result exists, through the extension point', function () {
    $this->app->bind(RegistrationResultInspector::class, fn () => new class implements RegistrationResultInspector
    {
        public function hasResult(Registration $registration): bool
        {
            return true;
        }
    });
    $r = ($this->reg)(($this->setup)(), null, ['attendance_status' => 'PRESENT']);

    ($this->mark)($this->manager, $r, 'ABSENT')->assertUnprocessable()->assertJsonPath('code', 'ATTENDANCE_RESULT_EXISTS');
    ($this->mark)($this->manager, $r, 'NOT_RECORDED')->assertUnprocessable()->assertJsonPath('code', 'ATTENDANCE_RESULT_EXISTS');
    ($this->mark)($this->manager, $r, 'PRESENT')->assertOk();
    expect($r->refresh()->attendance_status->value)->toBe('PRESENT');
});

it('lists confirmed participants sorted, for sports management only', function () {
    $series = ($this->setup)();
    ($this->reg)($series, User::factory()->create(['last_name' => 'Zola', 'first_name' => 'Anna']));
    ($this->reg)($series, User::factory()->create(['last_name' => 'Abel', 'first_name' => 'Paul', 'license_number' => 'L123']), ['attendance_status' => 'PRESENT']);
    ($this->reg)($series, User::factory()->create(['last_name' => 'Cancelled']), ['status' => RegistrationStatus::Cancelled]);

    $this->actingAs($this->competitor)->getJson("/api/v1/series/{$series->uuid}/participants")->assertForbidden();
    $this->actingAs($this->manager)->getJson("/api/v1/series/{$series->uuid}/participants")->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.competitor.last_name', 'Abel')
        ->assertJsonPath('data.0.competitor.license_number', 'L123')
        ->assertJsonPath('data.0.attendance_status', 'PRESENT')
        ->assertJsonPath('data.1.competitor.last_name', 'Zola')
        ->assertJsonPath('meta.attendance_open', true);
});

it('serves the sheet only once registrations are closed, without cancelled registrations', function () {
    $series = ($this->setup)();
    ($this->reg)($series, User::factory()->create(['last_name' => 'Abel', 'first_name' => 'Paul', 'license_number' => 'L123']));
    ($this->reg)($series, User::factory()->create(['last_name' => 'Gone']), ['status' => RegistrationStatus::Cancelled]);

    $this->actingAs($this->competitor)->getJson("/api/v1/series/{$series->uuid}/attendance-sheet")->assertForbidden();
    $this->actingAs($this->manager)->getJson("/api/v1/series/{$series->uuid}/attendance-sheet")->assertOk()
        ->assertJsonCount(1, 'data.participants')
        ->assertJsonPath('data.participants.0.license_number', 'L123')
        ->assertJsonPath('data.series.start_time', '09:00')
        ->assertJsonStructure(['data' => ['competition' => ['name'], 'discipline' => ['name'], 'series' => ['date', 'end_time']]]);

    $competition = $series->competitionDiscipline->competition;
    $competition->update(['status' => CompetitionStatus::Finished]);
    $this->actingAs($this->manager)->getJson("/api/v1/series/{$series->uuid}/attendance-sheet")->assertOk();
});

it('refuses the sheet outside closed or finished competitions and for cancelled series', function (CompetitionStatus $status, array $series) {
    $s = ($this->setup)($status, $series);
    $this->actingAs($this->manager)->getJson("/api/v1/series/{$s->uuid}/attendance-sheet")->assertUnprocessable()->assertJsonPath('code', 'ATTENDANCE_SHEET_NOT_AVAILABLE');
})->with([
    'draft' => [CompetitionStatus::Draft, []],
    'published' => [CompetitionStatus::Published, []],
    'open' => [CompetitionStatus::RegistrationsOpen, []],
    'cancelled competition' => [CompetitionStatus::Cancelled, []],
    'cancelled series' => [CompetitionStatus::RegistrationsClosed, ['is_cancelled' => true]],
]);
