<?php

use App\Contracts\CompetitionRegistrationInspector;
use App\Enums\CompetitionStatus;
use App\Models\AuditLog;
use App\Models\Competition;
use App\Models\Discipline;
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
    $this->payload = fn (array $override = []) => array_merge([
        'name' => 'Championnat départemental',
        'shooting_range_id' => $this->range->uuid,
        'start_date' => '2027-03-06',
        'end_date' => '2027-03-07',
        'description' => 'Deux jours',
        'discipline_ids' => [$this->discipline->uuid],
    ], $override);
    $this->make = fn (CompetitionStatus $status = CompetitionStatus::Draft, array $attrs = []) => Competition::factory()->status($status)->create(array_merge([
        'shooting_range_id' => $this->range->id, 'sport_season_id' => $this->season->id,
        'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ], $attrs));
});

it('requires authentication and restricts writes to sports management', function () {
    $competition = ($this->make)();

    $this->getJson('/api/v1/competitions')->assertUnauthorized();
    $this->getJson("/api/v1/competitions/{$competition->uuid}")->assertUnauthorized();
    $this->postJson('/api/v1/competitions', ($this->payload)())->assertUnauthorized();

    $this->actingAs($this->competitor)->postJson('/api/v1/competitions', ($this->payload)())->assertForbidden();
    $this->actingAs($this->competitor)->patchJson("/api/v1/competitions/{$competition->uuid}", ['name' => 'X'])->assertForbidden();
    $this->actingAs($this->competitor)->deleteJson("/api/v1/competitions/{$competition->uuid}")->assertStatus(405);
});

it('creates a draft computed on the season, with disciplines and audit', function () {
    $response = $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)())
        ->assertCreated()
        ->assertJsonPath('data.status', 'DRAFT')
        ->assertJsonPath('data.season.id', $this->season->uuid)
        ->assertJsonPath('data.shooting_range.id', $this->range->uuid)
        ->assertJsonPath('data.disciplines.0.id', $this->discipline->uuid)
        ->assertJsonPath('data.created_by', $this->manager->uuid);

    $competition = Competition::where('uuid', $response->json('data.id'))->sole();
    expect($competition->created_by)->toBe($this->manager->id)->and($competition->archived_at)->toBeNull()
        ->and(Str::isUuid($competition->uuid, 7))->toBeTrue();

    $log = AuditLog::where('action', 'COMPETITION_CREATED')->sole();
    expect($log->entity_id)->toBe($competition->uuid)->and($log->new_values['discipline_ids'])->toBe([$this->discipline->uuid]);
});

it('ignores status and archive fields sent by the client', function () {
    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['status' => 'PUBLISHED', 'archived_at' => now()->toIso8601String(), 'sport_season_id' => 1]))
        ->assertCreated()->assertJsonPath('data.status', 'DRAFT')->assertJsonPath('data.archived_at', null);
});

it('allows past dates and an empty discipline list', function () {
    $past = SportSeason::factory()->between('2020-09-01', '2021-08-31')->create();

    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['start_date' => '2021-01-10', 'end_date' => '2021-01-10', 'discipline_ids' => []]))
        ->assertCreated()->assertJsonPath('data.season.id', $past->uuid)->assertJsonCount(0, 'data.disciplines');
});

it('validates input', function () {
    $this->actingAs($this->manager)->postJson('/api/v1/competitions', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'shooting_range_id', 'start_date', 'end_date']);
    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['end_date' => '2027-03-01']))
        ->assertUnprocessable()->assertJsonValidationErrors(['end_date']);
    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['discipline_ids' => [$this->discipline->uuid, $this->discipline->uuid]]))
        ->assertUnprocessable()->assertJsonValidationErrors(['discipline_ids.1']);
    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['discipline_ids' => [fake()->uuid()]]))
        ->assertUnprocessable()->assertJsonValidationErrors(['discipline_ids']);
    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['shooting_range_id' => fake()->uuid()]))
        ->assertUnprocessable()->assertJsonValidationErrors(['shooting_range_id']);
    expect(Competition::count())->toBe(0);
});

it('refuses periods spanning seasons, outside any season, and inactive seasons', function () {
    SportSeason::factory()->between('2027-09-01', '2028-08-31')->create();
    $inactive = SportSeason::factory()->between('2030-09-01', '2031-08-31')->inactive()->create();

    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['start_date' => '2027-08-30', 'end_date' => '2027-09-02']))
        ->assertUnprocessable()->assertJsonPath('code', 'PERIOD_SPANS_SEASONS');
    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['start_date' => '2010-01-01', 'end_date' => '2010-01-02']))
        ->assertUnprocessable()->assertJsonPath('code', 'PERIOD_NOT_IN_SEASON');
    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['start_date' => '2030-10-01', 'end_date' => '2030-10-02']))
        ->assertUnprocessable()->assertJsonPath('code', 'SEASON_INACTIVE');
    expect(Competition::count())->toBe(0)->and($inactive->is_active)->toBeFalse();
});

it('refuses inactive stands and disciplines for new associations only', function () {
    $inactiveRange = ShootingRange::factory()->inactive()->create();
    $inactiveDiscipline = Discipline::factory()->inactive()->create();

    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['shooting_range_id' => $inactiveRange->uuid]))
        ->assertUnprocessable()->assertJsonPath('code', 'SHOOTING_RANGE_INACTIVE');
    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['discipline_ids' => [$inactiveDiscipline->uuid]]))
        ->assertUnprocessable()->assertJsonPath('code', 'DISCIPLINE_INACTIVE');
    expect(Competition::count())->toBe(0);

    $competition = ($this->make)();
    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", ['discipline_ids' => [$inactiveDiscipline->uuid]])
        ->assertUnprocessable()->assertJsonPath('code', 'DISCIPLINE_INACTIVE');
    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", ['shooting_range_id' => $inactiveRange->uuid])
        ->assertUnprocessable()->assertJsonPath('code', 'SHOOTING_RANGE_INACTIVE');
});

it('keeps inactive stand and disciplines visible and untouched on historical competitions', function () {
    $competition = ($this->make)(CompetitionStatus::Published);
    $competition->competitionDisciplines()->create(['discipline_id' => $this->discipline->id]);
    $this->discipline->forceFill(['is_active' => false])->save();
    $this->range->forceFill(['is_active' => false])->save();

    $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$competition->uuid}")->assertOk()
        ->assertJsonPath('data.shooting_range.is_active', false)->assertJsonPath('data.disciplines.0.is_active', false);

    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", [
        'name' => 'Renommée', 'shooting_range_id' => $this->range->uuid, 'discipline_ids' => [$this->discipline->uuid],
    ])->assertOk()->assertJsonPath('data.name', 'Renommée');
});

it('hides drafts and archived competitions from competitors but shows cancelled ones', function () {
    $draft = ($this->make)();
    $published = ($this->make)(CompetitionStatus::Published);
    $cancelled = ($this->make)(CompetitionStatus::Cancelled);
    $archived = ($this->make)(CompetitionStatus::Finished, ['archived_at' => now()]);

    $ids = collect($this->actingAs($this->competitor)->getJson('/api/v1/competitions?per_page=100')->assertOk()->json('data'))->pluck('id');
    expect($ids->all())->toEqualCanonicalizing([$published->uuid, $cancelled->uuid]);

    $this->actingAs($this->competitor)->getJson('/api/v1/competitions?status=DRAFT&archived=include')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$draft->uuid}")->assertNotFound();
    $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$archived->uuid}")->assertNotFound();
    $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$cancelled->uuid}")->assertOk()->assertJsonPath('data.status', 'CANCELLED');

    $response = $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$published->uuid}")->assertOk();
    expect($response->json('data'))->not->toHaveKeys(['created_by', 'archived_at', 'can_edit']);
});

it('lets sports management see everything and filter archives', function () {
    ($this->make)();
    ($this->make)(CompetitionStatus::Published);
    $archived = ($this->make)(CompetitionStatus::Cancelled, ['archived_at' => now()]);

    $this->actingAs($this->manager)->getJson('/api/v1/competitions')->assertOk()->assertJsonCount(2, 'data');
    $this->actingAs($this->manager)->getJson('/api/v1/competitions?archived=include')->assertOk()->assertJsonCount(3, 'data');
    $this->actingAs($this->manager)->getJson('/api/v1/competitions?archived=only')->assertOk()->assertJsonPath('data.0.id', $archived->uuid);
    $this->actingAs($this->manager)->getJson('/api/v1/competitions?status=PUBLISHED&season='.$this->season->uuid)->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->manager)->getJson('/api/v1/competitions?status=NOPE')->assertUnprocessable();
    $this->actingAs($this->manager)->getJson("/api/v1/competitions/{$archived->uuid}")->assertOk()->assertJsonPath('data.can_edit', false);
});

it('updates a draft fully, recomputes the season and audits old/new values', function () {
    $next = SportSeason::factory()->between('2027-09-01', '2028-08-31')->create();
    $other = Discipline::factory()->create();
    $competition = ($this->make)();
    $competition->competitionDisciplines()->create(['discipline_id' => $this->discipline->id]);

    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", [
        'name' => 'Nouveau nom', 'start_date' => '2027-10-02', 'end_date' => '2027-10-03', 'discipline_ids' => [$other->uuid],
    ])->assertOk()->assertJsonPath('data.season.id', $next->uuid)->assertJsonPath('data.disciplines.0.id', $other->uuid);

    $log = AuditLog::where('action', 'COMPETITION_UPDATED')->sole();
    expect($log->old_values['name'])->not->toBe('Nouveau nom')->and($log->new_values['name'])->toBe('Nouveau nom')
        ->and($log->new_values['discipline_ids'])->toBe([$other->uuid])->and($log->old_values['discipline_ids'])->toBe([$this->discipline->uuid])
        ->and($log->old_values)->not->toHaveKey('shooting_range_id');
    expect($competition->competitionDisciplines()->count())->toBe(1);
});

it('does not audit a no-op update and refuses date changes crossing seasons', function () {
    $competition = ($this->make)();

    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", ['name' => $competition->name, 'start_date' => '2027-03-06'])->assertOk();
    expect(AuditLog::where('action', 'COMPETITION_UPDATED')->count())->toBe(0);

    SportSeason::factory()->between('2027-09-01', '2028-08-31')->create();
    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", ['end_date' => '2027-09-05'])
        ->assertUnprocessable()->assertJsonPath('code', 'PERIOD_SPANS_SEASONS');
});

it('refuses moving a competition into an inactive season but keeps an inactive current season', function () {
    $competition = ($this->make)();
    SportSeason::factory()->between('2027-09-01', '2028-08-31')->inactive()->create();

    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", ['start_date' => '2027-10-01', 'end_date' => '2027-10-01'])
        ->assertUnprocessable()->assertJsonPath('code', 'SEASON_INACTIVE');

    $this->season->forceFill(['is_active' => false])->save();
    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", ['start_date' => '2027-03-08', 'end_date' => '2027-03-09'])->assertOk();
});

it('applies the edit matrix per status', function (CompetitionStatus $status, bool $descriptive, bool $planning) {
    $competition = ($this->make)($status);
    $other = Discipline::factory()->create();
    $patch = fn (array $data) => $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", $data);

    $descriptive
        ? $patch(['name' => 'Renommée', 'description' => 'Autre', 'shooting_range_id' => ShootingRange::factory()->create()->uuid])->assertOk()
        : $patch(['name' => 'Renommée'])->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_NOT_EDITABLE');

    if ($descriptive) {
        $planning
            ? $patch(['start_date' => '2027-03-10', 'end_date' => '2027-03-11', 'discipline_ids' => [$other->uuid]])->assertOk()
            : $patch(['start_date' => '2027-03-10', 'end_date' => '2027-03-11'])->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DATES_LOCKED');
        if (! $planning) {
            $patch(['discipline_ids' => [$other->uuid]])->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DISCIPLINES_LOCKED');
        }
    }
})->with([
    'DRAFT' => [CompetitionStatus::Draft, true, true],
    'PUBLISHED' => [CompetitionStatus::Published, true, true],
    'REGISTRATIONS_OPEN' => [CompetitionStatus::RegistrationsOpen, true, false],
    'REGISTRATIONS_CLOSED' => [CompetitionStatus::RegistrationsClosed, true, false],
    'FINISHED' => [CompetitionStatus::Finished, false, false],
    'CANCELLED' => [CompetitionStatus::Cancelled, false, false],
]);

it('locks dates and disciplines of a published competition once registrations exist', function () {
    $this->app->bind(CompetitionRegistrationInspector::class, fn () => new class implements CompetitionRegistrationInspector
    {
        public function hasRegistrations(Competition $competition): bool
        {
            return true;
        }
    });
    $competition = ($this->make)(CompetitionStatus::Published);

    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", ['end_date' => '2027-03-08'])
        ->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DATES_LOCKED');
    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", ['name' => 'Ok'])->assertOk()
        ->assertJsonPath('data.can_edit_planning', false);
});

it('never changes status or archive through update', function () {
    $competition = ($this->make)();

    $this->actingAs($this->manager)->patchJson("/api/v1/competitions/{$competition->uuid}", ['status' => 'PUBLISHED', 'archived_at' => now()->toIso8601String(), 'name' => 'Ok'])->assertOk();
    expect($competition->refresh()->status)->toBe(CompetitionStatus::Draft)->and($competition->archived_at)->toBeNull();
});

it('enforces database constraints', function () {
    $competition = ($this->make)();

    expect(fn () => DB::table('competition_disciplines')->insert([
        ['uuid' => fake()->uuid(), 'competition_id' => $competition->id, 'discipline_id' => $this->discipline->id],
        ['uuid' => fake()->uuid(), 'competition_id' => $competition->id, 'discipline_id' => $this->discipline->id],
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('competitions')->where('id', $competition->id)->update(['end_date' => '2020-01-01']))->toThrow(QueryException::class);
    expect(fn () => DB::table('competitions')->where('id', $competition->id)->update(['status' => 'BOGUS']))->toThrow(QueryException::class);
    expect(fn () => DB::table('shooting_ranges')->where('id', $this->range->id)->delete())->toThrow(QueryException::class);
});

it('locks season, stand and disciplines in a stable order when creating', function () {
    $second = Discipline::factory()->create();
    $locks = [];
    DB::listen(function ($query) use (&$locks) {
        if (preg_match('/from `(sport_seasons|shooting_ranges|disciplines)`.* for update/i', $query->sql, $m)) {
            $locks[] = $m[1];
        }
    });

    $this->actingAs($this->manager)->postJson('/api/v1/competitions', ($this->payload)(['discipline_ids' => [$second->uuid, $this->discipline->uuid]]))->assertCreated();

    expect($locks)->toBe(['sport_seasons', 'shooting_ranges', 'disciplines']);
});
