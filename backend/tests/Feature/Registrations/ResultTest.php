<?php

use App\Enums\CompetitionStatus;
use App\Enums\RegistrationStatus;
use App\Models\AuditLog;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Registration;
use App\Models\Result;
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
    $this->reg = fn (Series $s, ?User $u = null, array $a = []) => Registration::factory()->create(array_merge(['user_id' => ($u ?? $this->competitor)->id, 'series_id' => $s->id, 'attendance_status' => 'PRESENT'], $a));
    $this->score = fn (?User $actor, Registration $r, mixed $score) => ($actor ? $this->actingAs($actor) : $this)->putJson("/api/v1/registrations/{$r->uuid}/result", ['score' => $score]);
    $this->finish = fn (Competition $c) => $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$c->uuid}/status", ['status' => 'FINISHED']);
});

it('records then corrects a score, auditing old and new values', function () {
    $r = ($this->reg)(($this->setup)());

    ($this->score)($this->manager, $r, 245.5)->assertOk()->assertJsonPath('data.score', '245.50');
    ($this->score)($this->manager, $r, '250')->assertOk()->assertJsonPath('data.score', '250.00');
    ($this->score)($this->manager, $r, 0)->assertOk();

    expect(Result::where('registration_id', $r->id)->count())->toBe(1);
    $logs = AuditLog::whereIn('action', ['RESULT_RECORDED', 'RESULT_CORRECTED'])->orderBy('id')->get();
    expect($logs->pluck('action')->all())->toBe(['RESULT_RECORDED', 'RESULT_CORRECTED', 'RESULT_CORRECTED'])
        ->and($logs[0]->old_values)->toBeNull()
        ->and($logs[0]->new_values['score'])->toBe('245.50')
        ->and($logs[1]->old_values)->toBe(['score' => '245.50'])
        ->and($logs[1]->new_values['score'])->toBe('250.00')
        ->and($logs[1]->actor_id)->toBe($this->manager->id)
        ->and($logs[2]->new_values['score'])->toBe('0.00');
});

it('is a no-op without audit when the score is unchanged', function () {
    $r = ($this->reg)(($this->setup)());
    ($this->score)($this->manager, $r, '12.5')->assertOk();
    ($this->score)($this->manager, $r, '12.50')->assertOk();

    expect(AuditLog::whereIn('action', ['RESULT_RECORDED', 'RESULT_CORRECTED'])->count())->toBe(1);
});

it('forbids competitors and guests', function () {
    $r = ($this->reg)(($this->setup)());
    ($this->score)(null, $r, 10)->assertUnauthorized();
    ($this->score)($this->competitor, $r, 10)->assertForbidden();
    expect(Result::count())->toBe(0);
});

it('validates the score', function (mixed $value) {
    $r = ($this->reg)(($this->setup)());
    ($this->score)($this->manager, $r, $value)->assertUnprocessable()->assertJsonMissingPath('code');
    expect(Result::count())->toBe(0);
})->with(['negative' => [-1], 'three decimals' => ['10.123'], 'text' => ['abc'], 'missing' => [null], 'overflow' => ['1000000']]);

it('accepts a large score without business maximum', function () {
    $r = ($this->reg)(($this->setup)());
    ($this->score)($this->manager, $r, '999999.99')->assertOk()->assertJsonPath('data.score', '999999.99');
});

it('requires a PRESENT attendance', function (string $attendance) {
    $r = ($this->reg)(($this->setup)(), null, ['attendance_status' => $attendance]);
    ($this->score)($this->manager, $r, 10)->assertUnprocessable()->assertJsonPath('code', 'RESULT_ATTENDANCE_NOT_PRESENT');
})->with(['NOT_RECORDED', 'ABSENT']);

it('rejects scores outside REGISTRATIONS_CLOSED', function (CompetitionStatus $status, string $code) {
    $r = ($this->reg)(($this->setup)($status));
    ($this->score)($this->manager, $r, 10)->assertUnprocessable()->assertJsonPath('code', $code);
    expect(Result::count())->toBe(0);
})->with([
    'open' => [CompetitionStatus::RegistrationsOpen, 'RESULT_NOT_OPEN'],
    'finished' => [CompetitionStatus::Finished, 'RESULT_COMPETITION_FINISHED'],
    'cancelled' => [CompetitionStatus::Cancelled, 'RESULT_COMPETITION_CANCELLED'],
]);

it('rejects scores on a cancelled series or registration', function () {
    ($this->score)($this->manager, ($this->reg)(($this->setup)(CompetitionStatus::RegistrationsClosed, ['is_cancelled' => true])), 10)
        ->assertUnprocessable()->assertJsonPath('code', 'RESULT_SERIES_CANCELLED');
    ($this->score)($this->manager, ($this->reg)(($this->setup)(), null, ['status' => RegistrationStatus::Cancelled]), 10)
        ->assertUnprocessable()->assertJsonPath('code', 'RESULT_REGISTRATION_CANCELLED');
});

it('makes the attendance refuse to leave PRESENT once a result exists', function () {
    $r = ($this->reg)(($this->setup)());
    ($this->score)($this->manager, $r, 10)->assertOk();

    $this->actingAs($this->manager)->patchJson("/api/v1/registrations/{$r->uuid}/attendance", ['attendance_status' => 'ABSENT'])
        ->assertUnprocessable()->assertJsonPath('code', 'ATTENDANCE_RESULT_EXISTS');
});

it('has no route to delete a result', function () {
    $r = ($this->reg)(($this->setup)());
    ($this->score)($this->manager, $r, 10)->assertOk();
    $this->actingAs($this->manager)->deleteJson("/api/v1/registrations/{$r->uuid}/result")->assertStatus(405);
    expect(Result::count())->toBe(1);
});

it('shows a competitor only their own results, immediately', function () {
    $series = ($this->setup)();
    $other = User::factory()->create();
    $mine = ($this->reg)($series);
    $theirs = ($this->reg)($series, $other);
    ($this->score)($this->manager, $mine, 98.25)->assertOk();
    ($this->score)($this->manager, $theirs, 77)->assertOk();

    $list = $this->actingAs($this->competitor)->getJson('/api/v1/me/registrations')->assertOk();
    $list->assertJsonCount(1, 'data')->assertJsonPath('data.0.result.score', '98.25');
    expect(json_encode($list->json()))->not->toContain('77.00');

    $this->actingAs($this->competitor)->getJson('/api/v1/me/registrations/history')->assertJsonPath('data.0.result.score', '98.25');
    $this->actingAs($this->other = $other)->getJson('/api/v1/me/registrations')->assertJsonPath('data.0.result.score', '77.00');
    $this->actingAs($this->competitor)->getJson('/api/v1/registrations')->assertForbidden();
    $this->actingAs($this->competitor)->getJson("/api/v1/series/{$series->uuid}/participants")->assertForbidden();
});

it('shows null for a registration without result and all results to sports management', function () {
    $series = ($this->setup)();
    $withResult = ($this->reg)($series);
    ($this->reg)($series, User::factory()->create());
    ($this->score)($this->manager, $withResult, 50)->assertOk();

    $this->actingAs($this->competitor)->getJson('/api/v1/me/registrations')->assertJsonPath('data.0.result.score', '50.00');
    $participants = $this->actingAs($this->manager)->getJson("/api/v1/series/{$series->uuid}/participants")->assertOk()->json('data');
    expect(collect($participants)->pluck('result.score')->filter()->values()->all())->toBe(['50.00'])
        ->and(collect($participants)->filter(fn ($p) => $p['result'] === null))->toHaveCount(1);
    $this->actingAs($this->manager)->getJson('/api/v1/registrations')->assertOk()->assertJsonFragment(['score' => '50.00']);
});

it('keeps the result when the series or the competition is cancelled', function () {
    $series = ($this->setup)();
    $r = ($this->reg)($series);
    ($this->score)($this->manager, $r, 33)->assertOk();

    $this->actingAs($this->manager)->postJson("/api/v1/series/{$series->uuid}/cancel")->assertOk();
    expect($r->refresh()->status)->toBe(RegistrationStatus::Cancelled)->and(Result::where('registration_id', $r->id)->value('score'))->toBe('33.00');
    $this->actingAs($this->competitor)->getJson('/api/v1/me/registrations/history')->assertJsonPath('data.0.result.score', '33.00');

    $series2 = ($this->setup)();
    $r2 = ($this->reg)($series2);
    ($this->score)($this->manager, $r2, 44)->assertOk();
    $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$series2->competitionDiscipline->competition->uuid}/status", ['status' => 'CANCELLED'])->assertOk();
    expect(Result::where('registration_id', $r2->id)->count())->toBe(1);
});

describe('completion conditions', function () {
    it('refuses FINISHED while a confirmed registration has no attendance', function () {
        $series = ($this->setup)();
        ($this->reg)($series, null, ['attendance_status' => 'NOT_RECORDED']);
        ($this->finish)($series->competitionDiscipline->competition)->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_FINISH_ATTENDANCE_INCOMPLETE');
    });

    it('refuses FINISHED while a PRESENT has no result', function () {
        $series = ($this->setup)();
        ($this->reg)($series);
        ($this->finish)($series->competitionDiscipline->competition)->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_FINISH_RESULT_MISSING');
        expect($series->competitionDiscipline->competition->fresh()->status)->toBe(CompetitionStatus::RegistrationsClosed);
    });

    it('finishes when every confirmed registration is settled, ignoring cancelled ones and absents', function () {
        $series = ($this->setup)();
        $present = ($this->reg)($series);
        ($this->reg)($series, User::factory()->create(), ['attendance_status' => 'ABSENT']);
        ($this->reg)($series, User::factory()->create(), ['attendance_status' => 'NOT_RECORDED', 'status' => RegistrationStatus::Cancelled]);
        ($this->score)($this->manager, $present, 10)->assertOk();

        ($this->finish)($series->competitionDiscipline->competition)->assertOk();
    });

    it('finishes a competition without registrations', function () {
        ($this->finish)(($this->setup)()->competitionDiscipline->competition)->assertOk();
    });

    it('freezes attendance and results after FINISHED', function () {
        $series = ($this->setup)();
        $r = ($this->reg)($series);
        ($this->score)($this->manager, $r, 10)->assertOk();
        ($this->finish)($series->competitionDiscipline->competition)->assertOk();

        ($this->score)($this->manager, $r, 11)->assertUnprocessable()->assertJsonPath('code', 'RESULT_COMPETITION_FINISHED');
        $this->actingAs($this->manager)->patchJson("/api/v1/registrations/{$r->uuid}/attendance", ['attendance_status' => 'ABSENT'])
            ->assertUnprocessable()->assertJsonPath('code', 'ATTENDANCE_COMPETITION_FINISHED');
        expect(Result::where('registration_id', $r->id)->value('score'))->toBe('10.00');
    });
});
