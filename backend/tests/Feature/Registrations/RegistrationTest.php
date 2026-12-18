<?php

use App\Contracts\CompetitionRegistrationInspector;
use App\Contracts\SeriesRegistrationInspector;
use App\Enums\CompetitionStatus;
use App\Models\AuditLog;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Registration;
use App\Models\Series;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
    $this->season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $this->range = ShootingRange::factory()->create();
    $this->discipline = Discipline::factory()->create();
    $this->competition = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create([
        'shooting_range_id' => $this->range->id, 'sport_season_id' => $this->season->id,
        'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ]);
    $this->link = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => $this->discipline->id]);
    $this->series = fn (array $a = [], ?CompetitionDiscipline $l = null) => Series::factory()->create(array_merge([
        'competition_discipline_id' => ($l ?? $this->link)->id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 2,
    ], $a));
    $this->register = fn (User $actor, Series $s, ?User $for = null) => $this->actingAs($actor)->postJson(
        "/api/v1/series/{$s->uuid}/registrations", $for ? ['user_id' => $for->uuid] : [],
    );
});

it('lets a competitor register himself with audit', function () {
    $series = ($this->series)();

    $response = ($this->register)($this->competitor, $series)->assertCreated()
        ->assertJsonPath('data.status', 'CONFIRMED')
        ->assertJsonPath('data.attendance_status', 'NOT_RECORDED')
        ->assertJsonPath('data.series.id', $series->uuid)
        ->assertJsonMissingPath('data.competitor');

    $registration = Registration::where('uuid', $response->json('data.id'))->sole();
    expect($registration->user_id)->toBe($this->competitor->id)->and($registration->created_by)->toBe($this->competitor->id)
        ->and(Str::isUuid($registration->uuid, 7))->toBeTrue();
    $log = AuditLog::where('action', 'REGISTRATION_CREATED')->sole();
    expect($log->entity_id)->toBe($registration->uuid)->and($log->actor_id)->toBe($this->competitor->id)
        ->and($log->new_values['series_id'])->toBe($series->uuid);
});

it('lets sports management register an active competitor', function () {
    $series = ($this->series)();

    ($this->register)($this->manager, $series, $this->competitor)->assertCreated()
        ->assertJsonPath('data.competitor.id', $this->competitor->uuid);

    $registration = Registration::sole();
    expect($registration->user_id)->toBe($this->competitor->id)->and($registration->created_by)->toBe($this->manager->id);
    expect(AuditLog::where('action', 'REGISTRATION_CREATED')->sole()->actor_id)->toBe($this->manager->id);
});

it('enforces roles and authentication', function () {
    $series = ($this->series)();
    $other = User::factory()->create();

    $this->postJson("/api/v1/series/{$series->uuid}/registrations")->assertUnauthorized();
    ($this->register)($this->competitor, $series, $other)->assertForbidden();
    ($this->register)($this->manager, $series)->assertUnprocessable()->assertJsonValidationErrors('user_id');
    expect(Registration::count())->toBe(0);

    // Un compétiteur peut citer son propre identifiant.
    ($this->register)($this->competitor, $series, $this->competitor)->assertCreated();
});

it('hides series of draft competitions from competitors', function () {
    $draft = Competition::factory()->status(CompetitionStatus::Draft)->create([
        'shooting_range_id' => $this->range->id, 'sport_season_id' => $this->season->id,
        'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ]);
    $link = CompetitionDiscipline::create(['competition_id' => $draft->id, 'discipline_id' => $this->discipline->id]);

    ($this->register)($this->competitor, ($this->series)([], $link))->assertNotFound();
});

it('rejects registration conditions with stable codes', function (string $code, Closure $arrange) {
    $series = ($this->series)();
    $user = $this->competitor;
    $arrange($this, $series, $user);

    ($this->register)($this->manager, $series, $user)->assertUnprocessable()->assertJsonPath('code', $code);
    expect(Registration::where('series_id', $series->id)->where('user_id', $user->id)->count())->toBeLessThanOrEqual(1);
})->with([
    'inactive competitor' => ['REGISTRATION_COMPETITOR_INACTIVE', fn ($t, $s, $u) => $u->forceFill(['status' => 'DISABLED'])->save()],
    'not a competitor' => ['REGISTRATION_USER_NOT_COMPETITOR', fn ($t, $s, &$u) => $u = $t->manager],
    'competition not open' => ['REGISTRATION_NOT_OPEN', fn ($t) => $t->competition->forceFill(['status' => CompetitionStatus::RegistrationsClosed])->save()],
    'competition published' => ['REGISTRATION_NOT_OPEN', fn ($t) => $t->competition->forceFill(['status' => CompetitionStatus::Published])->save()],
    'series cancelled' => ['REGISTRATION_SERIES_CANCELLED', fn ($t, $s) => $s->forceFill(['is_cancelled' => true])->save()],
    'series full' => ['REGISTRATION_SERIES_FULL', fn ($t, $s) => Registration::factory()->count(2)->create(['series_id' => $s->id])],
    'duplicate' => ['REGISTRATION_DUPLICATE', fn ($t, $s, $u) => Registration::factory()->create(['series_id' => $s->id, 'user_id' => $u->id])],
    'overlap' => ['REGISTRATION_OVERLAP', fn ($t, $s, $u) => Registration::factory()->create([
        'user_id' => $u->id, 'series_id' => ($t->series)(['start_time' => '09:30', 'end_time' => '10:30', 'competition_discipline_id' => CompetitionDiscipline::create(['competition_id' => $t->competition->id, 'discipline_id' => Discipline::factory()->create()->id])->id])->id,
    ])],
]);

it('allows consecutive series, separate days and ignores cancelled registrations of overlapping slots', function () {
    $other = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $first = ($this->series)();
    ($this->register)($this->competitor, $first)->assertCreated();

    ($this->register)($this->competitor, ($this->series)(['start_time' => '10:00', 'end_time' => '11:00'], $other))->assertCreated();
    ($this->register)($this->competitor, ($this->series)(['start_time' => '08:00', 'end_time' => '09:00'], $other))->assertCreated();
    ($this->register)($this->competitor, ($this->series)(['date' => '2027-03-07'], $other))->assertCreated();

    $cancelledOverlap = ($this->series)(['start_time' => '09:15', 'end_time' => '09:45', 'is_cancelled' => true], $other);
    Registration::factory()->create(['series_id' => $cancelledOverlap->id, 'user_id' => User::factory()->create()->id]);
    expect(Registration::count())->toBe(5);
});

it('does not count cancelled registrations and creates a new row on re-registration', function () {
    $series = ($this->series)(['capacity' => 1]);
    $old = Registration::factory()->cancelled()->create(['series_id' => $series->id, 'user_id' => $this->competitor->id]);

    ($this->register)($this->competitor, $series)->assertCreated();

    expect(Registration::where('series_id', $series->id)->count())->toBe(2)->and($old->fresh()->status->value)->toBe('CANCELLED');
});

it('rejects a second confirmed row for the same competitor and series at database level', function () {
    $series = ($this->series)();
    Registration::factory()->create(['series_id' => $series->id, 'user_id' => $this->competitor->id]);

    expect(fn () => Registration::factory()->create(['series_id' => $series->id, 'user_id' => $this->competitor->id]))
        ->toThrow(QueryException::class);
    Registration::factory()->cancelled()->count(2)->create(['series_id' => $series->id, 'user_id' => $this->competitor->id]);
    expect(Registration::count())->toBe(3);
});

it('lists my registrations sorted by series date and only mine', function () {
    $late = Registration::factory()->create(['user_id' => $this->competitor->id, 'series_id' => ($this->series)(['date' => '2027-03-07'])->id]);
    $early = Registration::factory()->create(['user_id' => $this->competitor->id, 'series_id' => ($this->series)(['date' => '2027-03-06', 'start_time' => '11:00', 'end_time' => '12:00'])->id]);
    Registration::factory()->create(['user_id' => User::factory()->create()->id, 'series_id' => ($this->series)()->id]);

    $this->getJson('/api/v1/me/registrations')->assertUnauthorized();
    $response = $this->actingAs($this->competitor)->getJson('/api/v1/me/registrations')->assertOk();

    expect(array_column($response->json('data'), 'id'))->toBe([$early->uuid, $late->uuid]);
    $response->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.competitor')->assertJsonMissingPath('data.0.cancellation_comment');
    expect($response->json('meta.total'))->toBe(2);
});

it('lists registrations for sports management with filters and forbids competitors', function () {
    $other = User::factory()->create(['last_name' => 'Zorro', 'first_name' => 'Diego']);
    $otherLink = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $a = Registration::factory()->create(['user_id' => $this->competitor->id, 'series_id' => ($this->series)()->id]);
    $b = Registration::factory()->create(['user_id' => $other->id, 'series_id' => ($this->series)([], $otherLink)->id]);

    $this->actingAs($this->competitor)->getJson('/api/v1/registrations')->assertForbidden();
    $ids = fn (string $query) => array_column($this->actingAs($this->manager)->getJson('/api/v1/registrations'.$query)->assertOk()->json('data'), 'id');

    expect($ids(''))->toHaveCount(2)
        ->and($ids('?last_name=zor'))->toBe([$b->uuid])
        ->and($ids('?first_name=die'))->toBe([$b->uuid])
        ->and($ids('?discipline_id='.$this->discipline->uuid))->toBe([$a->uuid])
        ->and($ids('?series_id='.$b->series->uuid))->toBe([$b->uuid])
        ->and($ids('?competition_id='.$this->competition->uuid))->toHaveCount(2)
        ->and($ids('?competition_id='.Str::uuid()))->toBe([]);
});

it('wires inspectors to real registrations', function () {
    $series = ($this->series)();
    $inspector = app(SeriesRegistrationInspector::class);
    expect($inspector->confirmedCount($series))->toBe(0)->and($inspector->hasHistory($series))->toBeFalse()
        ->and(app(CompetitionRegistrationInspector::class)->hasRegistrations($this->competition))->toBeFalse();

    Registration::factory()->cancelled()->create(['series_id' => $series->id]);
    expect($inspector->confirmedCount($series))->toBe(0)->and($inspector->hasHistory($series))->toBeTrue()
        ->and(app(CompetitionRegistrationInspector::class)->hasRegistrations($this->competition))->toBeTrue();

    Registration::factory()->create(['series_id' => $series->id]);
    expect($inspector->confirmedCount($series))->toBe(1);
});

it('forbids lowering capacity below confirmed registrations and editing the schedule', function () {
    $series = ($this->series)(['capacity' => 3]);
    Registration::factory()->count(2)->create(['series_id' => $series->id]);

    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['capacity' => 1])->assertUnprocessable();
    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['start_time' => '09:30'])->assertUnprocessable();
    $this->actingAs($this->manager)->deleteJson("/api/v1/series/{$series->uuid}")->assertUnprocessable();
    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['capacity' => 2])->assertOk();
});
