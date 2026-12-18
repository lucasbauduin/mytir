<?php

use App\Contracts\SeriesCancellationHandler;
use App\Contracts\SeriesRegistrationInspector;
use App\Enums\CompetitionStatus;
use App\Models\AuditLog;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Series;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $this->manager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $range = ShootingRange::factory()->create();
    $this->discipline = Discipline::factory()->create();
    $this->make = function (CompetitionStatus $status = CompetitionStatus::Published) use ($season, $range) {
        $competition = Competition::factory()->status($status)->create([
            'shooting_range_id' => $range->id, 'sport_season_id' => $season->id,
            'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
        ]);
        $link = CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => $this->discipline->id]);

        return [$competition, $link];
    };
    $this->series = fn (CompetitionDiscipline $link, array $a = []) => Series::factory()->create(array_merge([
        'competition_discipline_id' => $link->id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 8,
    ], $a));
    $this->fakeHistory = function (bool $history) {
        $this->app->instance(SeriesRegistrationInspector::class, new class($history) implements SeriesRegistrationInspector
        {
            public function __construct(private bool $history) {}

            public function confirmedCount(Series $series): int
            {
                return $this->history ? 1 : 0;
            }

            public function hasHistory(Series $series): bool
            {
                return $this->history;
            }
        });
    };
});

it('restricts cancellation and deletion to sports management', function () {
    [, $link] = ($this->make)();
    $series = ($this->series)($link);

    $this->postJson("/api/v1/series/{$series->uuid}/cancel")->assertUnauthorized();
    $this->deleteJson("/api/v1/series/{$series->uuid}")->assertUnauthorized();
    $this->actingAs($this->competitor)->postJson("/api/v1/series/{$series->uuid}/cancel")->assertForbidden();
    $this->actingAs($this->competitor)->deleteJson("/api/v1/series/{$series->uuid}")->assertForbidden();
    expect($series->fresh()->is_cancelled)->toBeFalse();
});

it('cancels a series, keeps it, audits it and calls the extension point', function () {
    $called = new ArrayObject;
    $this->app->instance(SeriesCancellationHandler::class, new class($called) implements SeriesCancellationHandler
    {
        public function __construct(private ArrayObject $called) {}

        public function cancelled(User $actor, Series $series): void
        {
            $this->called->append([$actor->id, $series->uuid, $series->is_cancelled]);
        }
    });
    [, $link] = ($this->make)();
    $series = ($this->series)($link);

    $this->actingAs($this->manager)->postJson("/api/v1/series/{$series->uuid}/cancel")
        ->assertOk()
        ->assertJsonPath('data.is_cancelled', true)
        ->assertJsonPath('data.can_edit', false)
        ->assertJsonPath('data.can_cancel', false);

    expect($series->fresh()->is_cancelled)->toBeTrue()
        ->and($called->getArrayCopy())->toBe([[$this->manager->id, $series->uuid, true]]);
    $log = AuditLog::where('action', 'SERIES_CANCELLED')->sole();
    expect($log->entity_id)->toBe($series->uuid)->and($log->actor_id)->toBe($this->manager->id)
        ->and($log->old_values)->toBe(['is_cancelled' => false])->and($log->new_values)->toBe(['is_cancelled' => true]);
});

it('refuses to cancel twice and makes a cancelled series read-only', function () {
    [, $link] = ($this->make)();
    $series = ($this->series)($link);
    $this->actingAs($this->manager)->postJson("/api/v1/series/{$series->uuid}/cancel")->assertOk();

    $this->actingAs($this->manager)->postJson("/api/v1/series/{$series->uuid}/cancel")
        ->assertUnprocessable()->assertJsonPath('code', 'SERIES_ALREADY_CANCELLED');
    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['capacity' => 9])
        ->assertUnprocessable()->assertJsonPath('code', 'SERIES_CANCELLED_NOT_EDITABLE');
    expect(AuditLog::where('action', 'SERIES_CANCELLED')->count())->toBe(1);
});

it('allows cancelling or deleting only while the competition is not closed', function (CompetitionStatus $status, bool $allowed) {
    [, $link] = ($this->make)($status);
    $cancel = ($this->series)($link);
    $delete = ($this->series)($link, ['start_time' => '11:00', 'end_time' => '12:00']);

    $a = $this->actingAs($this->manager)->postJson("/api/v1/series/{$cancel->uuid}/cancel");
    $b = $this->actingAs($this->manager)->deleteJson("/api/v1/series/{$delete->uuid}");

    if ($allowed) {
        $a->assertOk();
        $b->assertNoContent();
    } else {
        $a->assertUnprocessable()->assertJsonPath('code', 'SERIES_COMPETITION_CLOSED');
        $b->assertUnprocessable()->assertJsonPath('code', 'SERIES_COMPETITION_CLOSED');
        expect(Series::count())->toBe(2)->and(AuditLog::count())->toBe(0);
    }
})->with([
    [CompetitionStatus::Draft, true],
    [CompetitionStatus::Published, true],
    [CompetitionStatus::RegistrationsOpen, true],
    [CompetitionStatus::RegistrationsClosed, true],
    [CompetitionStatus::Finished, false],
    [CompetitionStatus::Cancelled, false],
]);

it('physically deletes a series without registration history and audits it', function () {
    [, $link] = ($this->make)();
    $series = ($this->series)($link);

    $this->actingAs($this->manager)->deleteJson("/api/v1/series/{$series->uuid}")->assertNoContent();

    expect(Series::count())->toBe(0);
    $log = AuditLog::where('action', 'SERIES_DELETED')->sole();
    expect($log->entity_id)->toBe($series->uuid)->and($log->new_values)->toBeNull()
        ->and($log->old_values['capacity'])->toBe(8);
});

it('can delete a cancelled series that has no history', function () {
    [, $link] = ($this->make)();
    $series = ($this->series)($link, ['is_cancelled' => true]);

    $this->actingAs($this->manager)->deleteJson("/api/v1/series/{$series->uuid}")->assertNoContent();
    expect(Series::count())->toBe(0);
});

it('refuses to delete a series with registration history, even cancelled', function () {
    ($this->fakeHistory)(true);
    [, $link] = ($this->make)();
    $series = ($this->series)($link, ['is_cancelled' => true]);

    $this->actingAs($this->manager)->deleteJson("/api/v1/series/{$series->uuid}")
        ->assertUnprocessable()->assertJsonPath('code', 'SERIES_HAS_REGISTRATION_HISTORY');
    expect(Series::count())->toBe(1)->and(AuditLog::count())->toBe(0);
});

it('exposes can_cancel and can_delete to sports management only', function () {
    [$competition, $link] = ($this->make)();
    ($this->series)($link);

    $this->actingAs($this->manager)->getJson("/api/v1/competitions/{$competition->uuid}/series")
        ->assertJsonPath('data.0.can_cancel', true)->assertJsonPath('data.0.can_delete', true);

    ($this->fakeHistory)(true);
    $this->actingAs($this->manager)->getJson("/api/v1/competitions/{$competition->uuid}/series")
        ->assertJsonPath('data.0.can_cancel', true)->assertJsonPath('data.0.can_delete', false);

    $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$competition->uuid}/series")
        ->assertJsonMissingPath('data.0.can_cancel')->assertJsonMissingPath('data.0.can_delete');
});

it('locks the competition before the series when cancelling and deleting', function () {
    [, $link] = ($this->make)();
    $series = ($this->series)($link);
    $order = [];
    DB::listen(function ($query) use (&$order) {
        if (preg_match('/from `(competitions|series)`.* for update/i', $query->sql, $m)) {
            $order[] = $m[1];
        }
    });

    $this->actingAs($this->manager)->postJson("/api/v1/series/{$series->uuid}/cancel")->assertOk();
    expect($order)->toBe(['competitions', 'series']);

    $order = [];
    $this->actingAs($this->manager)->deleteJson("/api/v1/series/{$series->uuid}")->assertNoContent();
    expect($order)->toBe(['competitions', 'series']);
});

it('cancels all active series of a competition in the same transaction, without touching others', function () {
    [$competition, $link] = ($this->make)(CompetitionStatus::RegistrationsOpen);
    [, $otherLink] = ($this->make)(CompetitionStatus::RegistrationsOpen);
    $a = ($this->series)($link);
    $b = ($this->series)($link, ['start_time' => '10:00', 'end_time' => '11:00']);
    $already = ($this->series)($link, ['start_time' => '12:00', 'end_time' => '13:00', 'is_cancelled' => true]);
    $other = ($this->series)($otherLink);

    $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$competition->uuid}/status", ['status' => 'CANCELLED'])->assertOk();

    expect(Series::whereIn('id', [$a->id, $b->id, $already->id])->where('is_cancelled', true)->count())->toBe(3)
        ->and($other->fresh()->is_cancelled)->toBeFalse()
        ->and(Series::count())->toBe(4);
    $audited = AuditLog::where('action', 'SERIES_CANCELLED')->pluck('entity_id')->all();
    expect($audited)->toHaveCount(2)->toContain($a->uuid, $b->uuid)
        ->and(AuditLog::where('action', 'COMPETITION_CANCELLED')->count())->toBe(1);
});

it('rolls the competition cancellation back if a series hook fails', function () {
    $this->app->instance(SeriesCancellationHandler::class, new class implements SeriesCancellationHandler
    {
        public function cancelled(User $actor, Series $series): void
        {
            throw new RuntimeException('boom');
        }
    });
    [$competition, $link] = ($this->make)(CompetitionStatus::RegistrationsOpen);
    $series = ($this->series)($link);

    $this->withoutExceptionHandling();
    expect(fn () => $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$competition->uuid}/status", ['status' => 'CANCELLED']))
        ->toThrow(RuntimeException::class);

    expect($competition->fresh()->status)->toBe(CompetitionStatus::RegistrationsOpen)
        ->and($series->fresh()->is_cancelled)->toBeFalse()
        ->and(AuditLog::count())->toBe(0);
});

it('does not allow deleting a draft competition that has series, cancelled or not', function () {
    [$competition, $link] = ($this->make)(CompetitionStatus::Draft);
    ($this->series)($link, ['is_cancelled' => true]);

    $this->actingAs($this->manager)->deleteJson("/api/v1/competitions/{$competition->uuid}")
        ->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DELETE_NOT_ALLOWED');
    $this->actingAs($this->manager)->getJson("/api/v1/competitions/{$competition->uuid}")->assertJsonPath('data.can_delete', false);
});

it('allows deleting a draft competition once its series are deleted', function () {
    [$competition, $link] = ($this->make)(CompetitionStatus::Draft);
    $series = ($this->series)($link);
    $this->actingAs($this->manager)->deleteJson("/api/v1/series/{$series->uuid}")->assertNoContent();

    $this->actingAs($this->manager)->getJson("/api/v1/competitions/{$competition->uuid}")->assertJsonPath('data.can_delete', true);
});

it('finishes a competition whose series are active or cancelled (no date-based condition)', function () {
    [$competition, $link] = ($this->make)(CompetitionStatus::RegistrationsClosed);
    ($this->series)($link);
    ($this->series)($link, ['start_time' => '11:00', 'end_time' => '12:00', 'is_cancelled' => true]);

    $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$competition->uuid}/status", ['status' => 'FINISHED'])
        ->assertOk()->assertJsonPath('data.status', 'FINISHED');
});
