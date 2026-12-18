<?php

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
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
    $this->other = User::factory()->create();
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $this->makeCompetition = fn (CompetitionStatus $s = CompetitionStatus::RegistrationsOpen) => Competition::factory()->status($s)->create([
        'shooting_range_id' => ShootingRange::factory()->create()->id, 'sport_season_id' => $season->id,
        'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ]);
    $this->competition = ($this->makeCompetition)();
    $this->link = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $this->series = fn (array $a = [], ?CompetitionDiscipline $l = null) => Series::factory()->create(array_merge([
        'competition_discipline_id' => ($l ?? $this->link)->id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 1,
    ], $a));
    $this->reg = fn (Series $s, ?User $u = null) => Registration::factory()->create(['user_id' => ($u ?? $this->competitor)->id, 'series_id' => $s->id]);
    $this->cancel = fn (User $actor, Registration $r, array $body = []) => $this->actingAs($actor)->postJson("/api/v1/registrations/{$r->uuid}/cancel", $body);
});

it('lets a competitor cancel his own registration, frees the place and audits', function () {
    $series = ($this->series)();
    $registration = ($this->reg)($series);

    ($this->cancel)($this->competitor, $registration)->assertOk()
        ->assertJsonPath('data.status', 'CANCELLED')
        ->assertJsonPath('data.cancellation_reason', 'USER_REQUEST')
        ->assertJsonMissingPath('data.cancellation_comment');

    $registration->refresh();
    expect($registration->cancelled_by)->toBe($this->competitor->id)->and($registration->cancelled_at)->not->toBeNull();
    $log = AuditLog::where('action', 'REGISTRATION_CANCELLED')->sole();
    expect($log->entity_id)->toBe($registration->uuid)->and($log->new_values['reason'])->toBe('USER_REQUEST');

    // La place est libérée et une réinscription crée une nouvelle ligne.
    $this->actingAs($this->other)->postJson("/api/v1/series/{$series->uuid}/registrations")->assertCreated();
    $this->actingAs($this->competitor)->postJson("/api/v1/series/{$series->uuid}/registrations")->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_SERIES_FULL');
});

it('allows re-registration after cancellation with a new row', function () {
    $series = ($this->series)();
    $registration = ($this->reg)($series);
    ($this->cancel)($this->competitor, $registration)->assertOk();

    $this->actingAs($this->competitor)->postJson("/api/v1/series/{$series->uuid}/registrations")->assertCreated();
    expect(Registration::where('user_id', $this->competitor->id)->count())->toBe(2);
});

it('lets sports management cancel with a management-only comment', function () {
    $registration = ($this->reg)(($this->series)());

    ($this->cancel)($this->manager, $registration, ['comment' => 'Demande par téléphone'])->assertOk()
        ->assertJsonPath('data.cancellation_reason', 'MANAGEMENT_REQUEST')
        ->assertJsonPath('data.cancellation_comment', 'Demande par téléphone')
        ->assertJsonPath('data.cancelled_by.id', $this->manager->uuid);

    expect($registration->refresh()->cancellation_comment)->toBe('Demande par téléphone');
});

it('forbids a competitor to send a comment or to cancel another registration', function () {
    $registration = ($this->reg)(($this->series)());

    $this->postJson("/api/v1/registrations/{$registration->uuid}/cancel")->assertUnauthorized();
    ($this->cancel)($this->competitor, $registration, ['comment' => 'x'])->assertUnprocessable();
    ($this->cancel)($this->other, $registration)->assertNotFound();
    expect($registration->refresh()->status->value)->toBe('CONFIRMED');
});

it('rejects an already cancelled registration', function () {
    $registration = ($this->reg)(($this->series)());
    ($this->cancel)($this->competitor, $registration)->assertOk();

    ($this->cancel)($this->competitor, $registration)->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_ALREADY_CANCELLED');
    ($this->cancel)($this->manager, $registration)->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_ALREADY_CANCELLED');
});

it('only allows normal cancellation while registrations are open', function (CompetitionStatus $status) {
    $competition = ($this->makeCompetition)($status);
    $link = CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $registration = ($this->reg)(($this->series)([], $link));

    foreach ([$this->competitor, $this->manager] as $actor) {
        ($this->cancel)($actor, $registration)->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_NOT_OPEN');
    }
    expect($registration->refresh()->status->value)->toBe('CONFIRMED');
})->with([CompetitionStatus::Published, CompetitionStatus::RegistrationsClosed, CompetitionStatus::Finished, CompetitionStatus::Cancelled]);

it('cancels confirmed registrations when a series is cancelled, without touching others', function () {
    $series = ($this->series)(['capacity' => 3]);
    $keep = ($this->series)(['start_time' => '11:00', 'end_time' => '12:00']);
    $a = ($this->reg)($series);
    $b = ($this->reg)($series, $this->other);
    $already = Registration::factory()->cancelled()->create(['user_id' => User::factory(), 'series_id' => $series->id]);
    $kept = ($this->reg)($keep);

    $this->actingAs($this->manager)->postJson("/api/v1/series/{$series->uuid}/cancel")->assertOk();

    foreach ([$a, $b] as $r) {
        $r->refresh();
        expect($r->status->value)->toBe('CANCELLED')->and($r->cancellation_reason)->toBe('SERIES_CANCELLED')->and($r->cancelled_by)->toBe($this->manager->id);
    }
    expect($already->refresh()->cancellation_reason)->toBe('USER_REQUEST')->and($kept->refresh()->status->value)->toBe('CONFIRMED')
        ->and(Registration::where('series_id', $series->id)->count())->toBe(3)
        ->and(AuditLog::where('action', 'REGISTRATION_CANCELLED')->count())->toBe(2);
});

it('cancels registrations with the competition reason when a competition is cancelled', function () {
    $a = ($this->reg)(($this->series)());
    $b = ($this->reg)(($this->series)(['start_time' => '11:00', 'end_time' => '12:00']), $this->other);

    $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$this->competition->uuid}/status", ['status' => 'CANCELLED'])->assertOk();

    foreach ([$a, $b] as $r) {
        expect($r->refresh()->status->value)->toBe('CANCELLED')->and($r->cancellation_reason)->toBe('COMPETITION_CANCELLED');
    }
});

it('cancels only future confirmed registrations when a competitor is deactivated', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-06 09:30', 'Europe/Paris'));
    $future = ($this->reg)(($this->series)(['start_time' => '11:00', 'end_time' => '12:00']));
    $started = ($this->reg)(($this->series)(['start_time' => '09:00', 'end_time' => '10:00']));
    $othersFuture = ($this->reg)(($this->series)(['start_time' => '13:00', 'end_time' => '14:00']), $this->other);
    $closed = ($this->makeCompetition)(CompetitionStatus::RegistrationsClosed);
    $closedLink = CompetitionDiscipline::create(['competition_id' => $closed->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $closedReg = ($this->reg)(($this->series)(['start_time' => '15:00', 'end_time' => '16:00'], $closedLink));
    $finished = ($this->makeCompetition)(CompetitionStatus::Finished);
    $finishedLink = CompetitionDiscipline::create(['competition_id' => $finished->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $finishedReg = ($this->reg)(($this->series)(['start_time' => '17:00', 'end_time' => '18:00'], $finishedLink));

    $this->actingAs($this->manager)->postJson("/api/v1/users/{$this->competitor->uuid}/deactivate")->assertOk();

    expect($future->refresh()->status->value)->toBe('CANCELLED')->and($future->cancellation_reason)->toBe('MANAGEMENT_REQUEST')
        ->and($closedReg->refresh()->status->value)->toBe('CANCELLED')
        ->and($started->refresh()->status->value)->toBe('CONFIRMED')
        ->and($finishedReg->refresh()->status->value)->toBe('CONFIRMED')
        ->and($othersFuture->refresh()->status->value)->toBe('CONFIRMED');
    expect(AuditLog::where('action', 'REGISTRATION_CANCELLED')->count())->toBe(2);
});

it('shows a competitor his own history with reasons but without comment or manager identity', function () {
    $series = ($this->series)(['capacity' => 3]);
    $mine = ($this->reg)($series);
    ($this->cancel)($this->manager, $mine, ['comment' => 'secret'])->assertOk();
    ($this->reg)($series, $this->other);

    $response = $this->actingAs($this->competitor)->getJson('/api/v1/me/registrations/history')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.cancellation_reason', 'MANAGEMENT_REQUEST')
        ->assertJsonPath('data.0.events.0.type', 'REGISTERED')
        ->assertJsonPath('data.0.events.1.origin', 'SPORTS_MANAGEMENT');

    expect($response->getContent())->not->toContain('secret')->not->toContain($this->manager->uuid)->not->toContain($this->other->uuid);
});

it('gives sports management the history of a series and of a competitor with comments', function () {
    $series = ($this->series)(['capacity' => 3]);
    $r = ($this->reg)($series);
    ($this->cancel)($this->manager, $r, ['comment' => 'note interne'])->assertOk();
    ($this->reg)($series, $this->other);

    $this->actingAs($this->manager)->getJson("/api/v1/series/{$series->uuid}/registrations/history")->assertOk()
        ->assertJsonCount(2, 'data')->assertJsonPath('data.1.cancellation_comment', 'note interne');
    $this->actingAs($this->manager)->getJson("/api/v1/users/{$this->competitor->uuid}/registrations/history")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.cancelled_by.id', $this->manager->uuid);

    $this->actingAs($this->competitor)->getJson("/api/v1/series/{$series->uuid}/registrations/history")->assertForbidden();
    $this->actingAs($this->competitor)->getJson("/api/v1/users/{$this->other->uuid}/registrations/history")->assertForbidden();
});
