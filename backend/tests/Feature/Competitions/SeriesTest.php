<?php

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
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $this->manager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
    $this->season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $this->range = ShootingRange::factory()->create();
    $this->discipline = Discipline::factory()->create();
    $this->make = function (CompetitionStatus $status = CompetitionStatus::Published) {
        $competition = Competition::factory()->status($status)->create([
            'shooting_range_id' => $this->range->id, 'sport_season_id' => $this->season->id,
            'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
        ]);
        $link = CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => $this->discipline->id]);

        return [$competition, $link];
    };
    [$this->competition, $this->link] = ($this->make)();
    $this->payload = fn (array $o = []) => array_merge([
        'discipline_id' => $this->discipline->uuid, 'date' => '2027-03-06',
        'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 8,
    ], $o);
    $this->url = fn (?Competition $c = null) => '/api/v1/competitions/'.($c ?? $this->competition)->uuid.'/series';
    $this->series = fn (array $a = [], ?CompetitionDiscipline $l = null) => Series::factory()->create(array_merge([
        'competition_discipline_id' => ($l ?? $this->link)->id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 8,
    ], $a));
    $this->fakeInspector = function (int $confirmed) {
        $this->app->instance(SeriesRegistrationInspector::class, new class($confirmed) implements SeriesRegistrationInspector
        {
            public function __construct(private int $confirmed) {}

            public function confirmedCount(Series $series): int
            {
                return $this->confirmed;
            }

            public function hasHistory(Series $series): bool
            {
                return $this->confirmed > 0;
            }
        });
    };
});

it('requires authentication and restricts writes to sports management', function () {
    $series = ($this->series)();

    $this->getJson(($this->url)())->assertUnauthorized();
    $this->getJson("/api/v1/series/{$series->uuid}")->assertUnauthorized();
    $this->postJson(($this->url)(), ($this->payload)())->assertUnauthorized();
    $this->actingAs($this->competitor)->postJson(($this->url)(), ($this->payload)())->assertForbidden();
    $this->actingAs($this->competitor)->patchJson("/api/v1/series/{$series->uuid}", ['capacity' => 9])->assertForbidden();
    expect(Series::count())->toBe(1);
});

it('creates a series with audit and uuid v7', function () {
    $response = $this->actingAs($this->manager)->postJson(($this->url)(), ($this->payload)())
        ->assertCreated()
        ->assertJsonPath('data.date', '2027-03-06')
        ->assertJsonPath('data.start_time', '09:00')
        ->assertJsonPath('data.end_time', '10:00')
        ->assertJsonPath('data.capacity', 8)
        ->assertJsonPath('data.is_cancelled', false)
        ->assertJsonPath('data.discipline.id', $this->discipline->uuid)
        ->assertJsonPath('data.competition_id', $this->competition->uuid)
        ->assertJsonPath('data.created_by', $this->manager->uuid);

    $series = Series::where('uuid', $response->json('data.id'))->sole();
    expect($series->created_by)->toBe($this->manager->id)->and(Str::isUuid($series->uuid, 7))->toBeTrue();
    $log = AuditLog::where('action', 'SERIES_CREATED')->sole();
    expect($log->entity_id)->toBe($series->uuid)->and($log->actor_id)->toBe($this->manager->id)
        ->and($log->new_values['capacity'])->toBe(8);
});

it('allows creation in DRAFT, PUBLISHED, REGISTRATIONS_OPEN and REGISTRATIONS_CLOSED only', function (CompetitionStatus $status, bool $allowed) {
    [$competition] = ($this->make)($status);
    $response = $this->actingAs($this->manager)->postJson(($this->url)($competition), ($this->payload)());

    $allowed ? $response->assertCreated() : $response->assertUnprocessable()->assertJsonPath('code', 'SERIES_COMPETITION_CLOSED');
})->with([
    [CompetitionStatus::Draft, true],
    [CompetitionStatus::Published, true],
    [CompetitionStatus::RegistrationsOpen, true],
    [CompetitionStatus::RegistrationsClosed, true],
    [CompetitionStatus::Finished, false],
    [CompetitionStatus::Cancelled, false],
]);

it('validates input and domain rules on creation', function (array $override, string $code) {
    $this->actingAs($this->manager)->postJson(($this->url)(), ($this->payload)($override))
        ->assertUnprocessable()->assertJsonPath('code', $code);
    expect(Series::count())->toBe(0);
})->with([
    'date before competition' => [['date' => '2027-03-05'], 'SERIES_DATE_OUTSIDE_COMPETITION'],
    'date after competition' => [['date' => '2027-03-08'], 'SERIES_DATE_OUTSIDE_COMPETITION'],
    'discipline not associated' => [['discipline_id' => '018f0000-0000-7000-8000-000000000000'], 'SERIES_DISCIPLINE_NOT_IN_COMPETITION'],
]);

it('rejects invalid formats, end not after start and capacity below one', function (array $override, string $field) {
    $this->actingAs($this->manager)->postJson(($this->url)(), ($this->payload)($override))
        ->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with([
    'end equals start' => [['end_time' => '09:00'], 'end_time'],
    'end before start' => [['end_time' => '08:00'], 'end_time'],
    'capacity zero' => [['capacity' => 0], 'capacity'],
    'capacity negative' => [['capacity' => -2], 'capacity'],
    'bad time' => [['start_time' => '9h'], 'start_time'],
    'missing discipline' => [['discipline_id' => null], 'discipline_id'],
]);

it('accepts the first day, the last day and capacity one without maximum', function () {
    $this->actingAs($this->manager)->postJson(($this->url)(), ($this->payload)(['date' => '2027-03-07', 'capacity' => 1, 'start_time' => '23:00', 'end_time' => '23:59']))->assertCreated();
    $this->actingAs($this->manager)->postJson(($this->url)(), ($this->payload)(['capacity' => 5000, 'start_time' => '00:00', 'end_time' => '00:01']))->assertCreated();
});

it('refuses overlaps per discipline, allows consecutive series, other disciplines, other days and ignores cancelled ones', function () {
    ($this->series)();
    $post = fn (array $o) => $this->actingAs($this->manager)->postJson(($this->url)(), ($this->payload)($o));

    foreach ([['09:30', '10:30'], ['08:00', '09:01'], ['09:15', '09:45'], ['08:00', '11:00'], ['09:00', '10:00']] as [$start, $end]) {
        $post(['start_time' => $start, 'end_time' => $end])->assertUnprocessable()->assertJsonPath('code', 'SERIES_OVERLAP');
    }

    $post(['start_time' => '10:00', 'end_time' => '11:00'])->assertCreated();
    $post(['start_time' => '08:00', 'end_time' => '09:00'])->assertCreated();
    $post(['date' => '2027-03-07'])->assertCreated();

    $other = Discipline::factory()->create();
    CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => $other->id]);
    $post(['discipline_id' => $other->uuid])->assertCreated();

    Series::query()->where('start_time', '10:00:00')->update(['is_cancelled' => true]);
    $post(['start_time' => '10:30', 'end_time' => '11:30'])->assertCreated();
});

it('does not apply overlaps across competitions', function () {
    [$other, $otherLink] = ($this->make)();
    ($this->series)([], $otherLink);

    $this->actingAs($this->manager)->postJson(($this->url)(), ($this->payload)())->assertCreated();
});

it('keeps series of an inactive discipline and allows creating new ones', function () {
    ($this->series)();
    $this->discipline->update(['is_active' => false]);

    $this->actingAs($this->manager)->getJson(($this->url)())->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->manager)->postJson(($this->url)(), ($this->payload)(['start_time' => '11:00', 'end_time' => '12:00']))->assertCreated();
});

it('lists series by date then start time, with cancelled ones visible', function () {
    ($this->series)(['date' => '2027-03-07', 'start_time' => '08:00', 'end_time' => '09:00']);
    ($this->series)(['start_time' => '14:00', 'end_time' => '15:00']);
    ($this->series)(['is_cancelled' => true]);

    $response = $this->actingAs($this->manager)->getJson(($this->url)())->assertOk()->assertJsonCount(3, 'data');
    expect(collect($response->json('data'))->map(fn ($s) => $s['date'].' '.$s['start_time'])->all())
        ->toBe(['2027-03-06 09:00', '2027-03-06 14:00', '2027-03-07 08:00'])
        ->and($response->json('data.0.is_cancelled'))->toBeTrue()
        ->and($response->json('data.0.can_edit'))->toBeFalse();
});

it('only lists the series of the requested competition', function () {
    [$other, $otherLink] = ($this->make)();
    ($this->series)([], $otherLink);
    ($this->series)();

    $this->actingAs($this->manager)->getJson(($this->url)())->assertJsonCount(1, 'data');
});

it('applies competition visibility to reads', function () {
    [$draft, $draftLink] = ($this->make)(CompetitionStatus::Draft);
    $draftSeries = ($this->series)([], $draftLink);
    [$cancelled, $cancelledLink] = ($this->make)(CompetitionStatus::Cancelled);
    $cancelledSeries = ($this->series)([], $cancelledLink);
    $visible = ($this->series)();

    $this->actingAs($this->competitor)->getJson(($this->url)($draft))->assertNotFound();
    $this->actingAs($this->competitor)->getJson("/api/v1/series/{$draftSeries->uuid}")->assertNotFound();
    $this->actingAs($this->manager)->getJson("/api/v1/series/{$draftSeries->uuid}")->assertOk();

    $this->actingAs($this->competitor)->getJson(($this->url)($cancelled))->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->competitor)->getJson("/api/v1/series/{$cancelledSeries->uuid}")->assertOk();

    $this->actingAs($this->competitor)->getJson("/api/v1/series/{$visible->uuid}")->assertOk()
        ->assertJsonPath('data.capacity', 8)->assertJsonMissingPath('data.created_by')->assertJsonMissingPath('data.can_edit');

    $archived = Competition::factory()->archived()->create(['shooting_range_id' => $this->range->id, 'sport_season_id' => $this->season->id]);
    $this->actingAs($this->competitor)->getJson(($this->url)($archived))->assertNotFound();
});

it('updates capacity and schedule with audit of old and new values', function () {
    $series = ($this->series)();

    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['capacity' => 12, 'start_time' => '09:30', 'end_time' => '10:30'])
        ->assertOk()->assertJsonPath('data.capacity', 12)->assertJsonPath('data.start_time', '09:30');

    $log = AuditLog::where('action', 'SERIES_UPDATED')->sole();
    expect($log->old_values)->toBe(['start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 8])
        ->and($log->new_values)->toBe(['start_time' => '09:30', 'end_time' => '10:30', 'capacity' => 12]);
});

it('does nothing and writes no audit when nothing changes', function () {
    $series = ($this->series)();

    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['capacity' => 8, 'date' => '2027-03-06'])->assertOk();
    expect(AuditLog::where('action', 'SERIES_UPDATED')->count())->toBe(0);
});

it('applies creation controls to updates', function (array $patch, string $code) {
    $series = ($this->series)();
    ($this->series)(['start_time' => '11:00', 'end_time' => '12:00']);

    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", $patch)
        ->assertUnprocessable()->assertJsonPath('code', $code);
    expect($series->fresh()->startTime())->toBe('09:00');
})->with([
    'date outside' => [['date' => '2027-03-09'], 'SERIES_DATE_OUTSIDE_COMPETITION'],
    'overlap' => [['end_time' => '11:30'], 'SERIES_OVERLAP'],
    'start moved after the stored end' => [['start_time' => '10:30'], 'SERIES_TIME_RANGE_INVALID'],
]);

it('ignores itself when checking overlaps on update', function () {
    $series = ($this->series)();

    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['start_time' => '09:15', 'end_time' => '09:45'])->assertOk();
});

it('rejects invalid values and a discipline change on update', function () {
    $series = ($this->series)();

    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['capacity' => 0])->assertUnprocessable()->assertJsonValidationErrors(['capacity']);
    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['discipline_id' => $this->discipline->uuid])->assertUnprocessable()->assertJsonValidationErrors(['discipline_id']);
});

it('refuses updating cancelled series and series of finished or cancelled competitions', function () {
    $cancelled = ($this->series)(['is_cancelled' => true]);
    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$cancelled->uuid}", ['capacity' => 20])
        ->assertUnprocessable()->assertJsonPath('code', 'SERIES_CANCELLED_NOT_EDITABLE');

    foreach ([CompetitionStatus::Finished, CompetitionStatus::Cancelled] as $status) {
        [, $link] = ($this->make)($status);
        $series = ($this->series)([], $link);
        $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['capacity' => 20])
            ->assertUnprocessable()->assertJsonPath('code', 'SERIES_COMPETITION_CLOSED');
    }
});

it('never lowers capacity below confirmed registrations but allows increases', function () {
    $series = ($this->series)(['capacity' => 10]);
    ($this->fakeInspector)(6);

    $patch = fn (int $capacity) => $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['capacity' => $capacity]);
    $patch(5)->assertUnprocessable()->assertJsonPath('code', 'SERIES_CAPACITY_BELOW_REGISTRATIONS');
    $patch(6)->assertOk();
    $patch(20)->assertOk()->assertJsonPath('data.capacity', 20);
});

it('locks date and schedule when confirmed registrations exist but not capacity', function (array $patch) {
    $series = ($this->series)();
    ($this->fakeInspector)(2);

    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", $patch)
        ->assertUnprocessable()->assertJsonPath('code', 'SERIES_SCHEDULE_LOCKED');
    $this->actingAs($this->manager)->getJson("/api/v1/series/{$series->uuid}")->assertJsonPath('data.can_edit_schedule', false);
})->with([
    'date' => [['date' => '2027-03-07']],
    'start' => [['start_time' => '08:30']],
    'end' => [['end_time' => '10:30']],
]);

it('refuses removing a discipline that has series but not one without', function () {
    ($this->series)();
    $spare = Discipline::factory()->create();
    CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => $spare->id]);

    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$this->competition->uuid}", ['discipline_ids' => [$spare->uuid]])
        ->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DISCIPLINE_HAS_SERIES');
    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$this->competition->uuid}", ['discipline_ids' => [$this->discipline->uuid]])->assertOk();
    expect(CompetitionDiscipline::where('competition_id', $this->competition->id)->count())->toBe(1);
});

it('refuses removing a discipline whose series are all cancelled, to keep history', function () {
    ($this->series)(['is_cancelled' => true]);
    $spare = Discipline::factory()->create();

    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$this->competition->uuid}", ['discipline_ids' => [$spare->uuid]])
        ->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DISCIPLINE_HAS_SERIES');
});

it('refuses changing competition dates that exclude non cancelled series', function () {
    ($this->series)(['date' => '2027-03-07']);
    ($this->series)(['date' => '2027-03-06', 'is_cancelled' => true, 'start_time' => '12:00', 'end_time' => '13:00']);

    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$this->competition->uuid}", ['start_date' => '2027-03-06', 'end_date' => '2027-03-06'])
        ->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DATES_EXCLUDE_SERIES');
    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$this->competition->uuid}", ['start_date' => '2027-03-07', 'end_date' => '2027-03-08'])->assertOk();
});

it('prevents deleting a draft competition that has series', function () {
    [$draft, $link] = ($this->make)(CompetitionStatus::Draft);
    ($this->series)([], $link);

    $this->actingAs($this->manager)->deleteJson("/api/v1/competitions/{$draft->uuid}")
        ->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DELETE_NOT_ALLOWED');
    $this->actingAs($this->manager)->getJson("/api/v1/competitions/{$draft->uuid}")->assertJsonPath('data.can_delete', false);
});

it('enforces database constraints', function () {
    $series = ($this->series)();

    expect(fn () => DB::table('series')->where('id', $series->id)->update(['capacity' => 0]))->toThrow(QueryException::class);
    expect(fn () => DB::table('series')->where('id', $series->id)->update(['end_time' => '09:00:00']))->toThrow(QueryException::class);
    expect(fn () => DB::table('competition_disciplines')->where('id', $this->link->id)->delete())->toThrow(QueryException::class);
});

it('locks the competition before reading series when writing, in a transaction', function () {
    $series = ($this->series)();
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        if (preg_match('/from `(competitions|series)`.* for update/i', $query->sql, $m)) {
            $queries[] = $m[1];
        }
    });

    $this->actingAs($this->manager)->postJson(($this->url)(), ($this->payload)(['start_time' => '11:00', 'end_time' => '12:00']))->assertCreated();
    $this->actingAs($this->manager)->patchJson("/api/v1/series/{$series->uuid}", ['capacity' => 9])->assertOk();

    expect($queries)->toBe(['competitions', 'competitions', 'series']);
});

it('does not write when the transaction fails on creation', function () {
    ($this->series)();
    $this->actingAs($this->manager)->postJson(($this->url)(), ($this->payload)())->assertUnprocessable();

    expect(Series::count())->toBe(1)->and(AuditLog::where('action', 'SERIES_CREATED')->count())->toBe(0);
});
