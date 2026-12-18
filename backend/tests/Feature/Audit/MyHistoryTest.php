<?php

use App\Enums\CompetitionStatus;
use App\Exceptions\ImmutableRecordException;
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
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create(['first_name' => 'Gilbert', 'last_name' => 'Gestionnaire']);
    $this->me = User::factory()->create();
    $this->other = User::factory()->create();
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $this->series = function (CompetitionStatus $status = CompetitionStatus::RegistrationsOpen, array $attrs = []) use ($season) {
        $competition = Competition::factory()->status($status)->create([
            'name' => 'Championnat du club', 'shooting_range_id' => ShootingRange::factory()->create()->id,
            'sport_season_id' => $season->id, 'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
        ]);
        $link = CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => Discipline::firstOrCreate(['name' => 'Carabine 10 m'], ['is_active' => true])->id]);

        return Series::factory()->create(array_merge([
            'competition_discipline_id' => $link->id, 'created_by' => $this->manager->id,
            'date' => '2027-03-06', 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 5,
        ], $attrs));
    };
    $this->history = fn (User $u, string $query = '') => $this->actingAs($u)->getJson('/api/v1/me/history'.$query);
});

it('requires an authenticated active account', function () {
    $this->getJson('/api/v1/me/history')->assertUnauthorized();
    ($this->history)($this->me)->assertOk()->assertJsonPath('data', []);
    ($this->history)(User::factory()->create(['status' => 'DISABLED']))->assertStatus(401);
});

it('records the subject on every registration and result action and lists them with readable labels', function () {
    $from = ($this->series)();
    $to = Series::factory()->create([
        'competition_discipline_id' => $from->competition_discipline_id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => '11:00', 'end_time' => '12:00', 'capacity' => 5,
    ]);

    $created = $this->actingAs($this->me)->postJson("/api/v1/series/{$from->uuid}/registrations")->assertCreated();
    $changed = $this->actingAs($this->me)->postJson('/api/v1/registrations/'.$created->json('data.id').'/change', ['series_id' => $to->uuid])->assertCreated();
    $this->actingAs($this->me)->postJson('/api/v1/registrations/'.$changed->json('data.id').'/cancel')->assertOk();

    foreach (['REGISTRATION_CREATED', 'REGISTRATION_SERIES_CHANGED', 'REGISTRATION_CANCELLED'] as $action) {
        expect(AuditLog::where('action', $action)->sole()->subject_user_id)->toBe($this->me->id);
    }

    $data = ($this->history)($this->me)->assertOk()->json('data');
    expect(array_column($data, 'type'))->toBe(['REGISTRATION_CANCELLED', 'REGISTRATION_SERIES_CHANGED', 'REGISTRATION_CREATED'])
        ->and($data[2])->toMatchArray([
            'type_label' => 'Inscription confirmée', 'origin' => 'COMPETITOR', 'origin_label' => 'Vous',
            'competition_name' => 'Championnat du club', 'discipline_name' => 'Carabine 10 m',
            'series_date' => '2027-03-06', 'series_start_time' => '09:00', 'series_end_time' => '10:00',
        ])
        ->and($data[0]['detail'])->toBe('À votre demande')
        ->and($data[2]['occurred_at'])->toMatch('/\+0[12]:00$/');
});

it('never leaks other competitors, manager identity, raw values or internal ids', function () {
    $series = ($this->series)();
    $this->actingAs($this->other)->postJson("/api/v1/series/{$series->uuid}/registrations")->assertCreated();
    $this->actingAs($this->manager)->postJson("/api/v1/series/{$series->uuid}/registrations", ['user_id' => $this->me->uuid])->assertCreated();
    $mine = Registration::where('user_id', $this->me->id)->sole();
    $this->actingAs($this->manager)->postJson("/api/v1/registrations/{$mine->uuid}/cancel", ['comment' => 'note interne secrète'])->assertOk();

    $response = ($this->history)($this->me)->assertOk();
    $data = $response->json('data');
    expect($data)->toHaveCount(2)
        ->and(array_column($data, 'origin'))->toBe(['SPORTS_MANAGEMENT', 'SPORTS_MANAGEMENT'])
        ->and(array_column($data, 'origin_label'))->toBe(['Gestion sportive', 'Gestion sportive'])
        ->and(array_keys($data[0]))->not->toContain('actor', 'old_values', 'new_values', 'description', 'entity_id');

    $raw = $response->getContent();
    foreach ([$this->manager->first_name, $this->manager->last_name, $this->manager->uuid, $this->other->uuid, $this->other->email, $this->me->uuid, 'note interne secrète'] as $secret) {
        expect($raw)->not->toContain($secret);
    }
    expect(($this->history)($this->other)->assertOk()->json('data'))->toHaveCount(1);
});

it('shows cascades and deactivation as system actions and keeps them out of other histories', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Paris'));
    $cancelled = ($this->series)();
    $future = ($this->series)(CompetitionStatus::RegistrationsOpen, ['start_time' => '14:00', 'end_time' => '15:00']);
    Registration::factory()->create(['user_id' => $this->me->id, 'series_id' => $cancelled->id]);
    Registration::factory()->create(['user_id' => $this->other->id, 'series_id' => $cancelled->id]);
    $this->actingAs($this->manager)->postJson("/api/v1/series/{$cancelled->uuid}/cancel")->assertOk();
    Registration::factory()->create(['user_id' => $this->me->id, 'series_id' => $future->id]);
    $this->actingAs($this->manager)->postJson("/api/v1/users/{$this->me->uuid}/deactivate")->assertOk();

    $entries = AuditLog::where('action', 'REGISTRATION_CANCELLED')->where('subject_user_id', $this->me->id)->get();
    expect($entries)->toHaveCount(2)->and($entries->pluck('actor_id')->unique()->all())->toBe([$this->manager->id]);

    $this->me->refresh()->forceFill(['status' => 'ACTIVE'])->save();
    $data = ($this->history)($this->me)->assertOk()->json('data');
    expect(array_column($data, 'origin'))->toBe(['SYSTEM', 'SYSTEM'])
        ->and(array_column($data, 'detail'))->toBe(['Désactivation de votre compte', 'Série annulée']);
    expect(collect(($this->history)($this->other)->json('data'))->pluck('origin')->all())->toBe(['SYSTEM']);
});

it('covers results and corrections for the competitor only, and excludes attendance and corrections after closing', function () {
    $series = ($this->series)(CompetitionStatus::RegistrationsClosed);
    $mine = Registration::factory()->create(['user_id' => $this->me->id, 'series_id' => $series->id, 'attendance_status' => 'PRESENT']);
    $theirs = Registration::factory()->create(['user_id' => $this->other->id, 'series_id' => $series->id, 'attendance_status' => 'PRESENT']);

    $this->actingAs($this->manager)->putJson("/api/v1/registrations/{$mine->uuid}/result", ['score' => '245.5'])->assertOk();
    $this->actingAs($this->manager)->putJson("/api/v1/registrations/{$mine->uuid}/result", ['score' => '250'])->assertOk();
    $this->actingAs($this->manager)->putJson("/api/v1/registrations/{$theirs->uuid}/result", ['score' => '111'])->assertOk();
    AuditLog::create(['actor_id' => $this->manager->id, 'subject_user_id' => $this->me->id, 'action' => 'ATTENDANCE_RECORDED', 'entity_type' => 'registration', 'entity_id' => 'x', 'description' => 'Présence']);
    AuditLog::create(['actor_id' => $this->manager->id, 'subject_user_id' => $this->me->id, 'action' => 'REGISTRATION_CORRECTION', 'entity_type' => 'registration', 'entity_id' => 'x', 'description' => 'Correction', 'new_values' => ['justification' => 'privé']]);

    $response = ($this->history)($this->me)->assertOk();
    $data = $response->json('data');
    expect(array_column($data, 'type'))->toBe(['RESULT_CORRECTED', 'RESULT_RECORDED'])
        ->and(array_column($data, 'score'))->toBe(['250.00', '245.50'])
        ->and($response->getContent())->not->toContain('111')->not->toContain('privé');
    expect(Result::count())->toBe(2);
});

it('paginates newest first and filters by Paris dates', function () {
    foreach ([['2026-12-01 10:00:00', 'RESULT_RECORDED'], ['2026-12-11 00:30:00', 'RESULT_CORRECTED'], ['2026-12-20 08:00:00', 'RESULT_CORRECTED']] as [$at, $action]) {
        $log = AuditLog::create(['actor_id' => null, 'subject_user_id' => $this->me->id, 'action' => $action, 'entity_type' => 'result', 'entity_id' => 'x', 'description' => 'd']);
        AuditLog::query()->getQuery()->where('id', $log->id)->update(['created_at' => $at]);
    }

    $page = ($this->history)($this->me, '?per_page=2')->assertOk();
    expect($page->json('data'))->toHaveCount(2)->and($page->json('meta.total'))->toBe(3)
        ->and($page->json('data.0.occurred_at'))->toStartWith('2026-12-20T08:00:00');

    expect(($this->history)($this->me, '?from=2026-12-11&to=2026-12-11')->json('data'))->toHaveCount(1);
    expect(($this->history)($this->me, '?from=2026-12-12')->json('data'))->toHaveCount(1);
    ($this->history)($this->me, '?from=2026-12-12&to=2026-12-01')->assertUnprocessable();
});

it('returns a generic entry when the series cannot be resolved', function () {
    AuditLog::create(['actor_id' => null, 'subject_user_id' => $this->me->id, 'action' => 'REGISTRATION_CREATED', 'entity_type' => 'registration', 'entity_id' => 'x', 'description' => 'd', 'new_values' => ['series_id' => 'absent']]);

    ($this->history)($this->me)->assertOk()->assertJsonPath('data.0.competition_name', null)->assertJsonPath('data.0.type_label', 'Inscription confirmée');
});

it('backfills earlier entries idempotently without touching the append-only guard', function () {
    $series = ($this->series)();
    $reg = Registration::factory()->create(['user_id' => $this->me->id, 'series_id' => $series->id]);
    $make = fn (string $action, array $new) => AuditLog::create(['actor_id' => $this->manager->id, 'action' => $action, 'entity_type' => 'registration', 'entity_id' => 'x', 'description' => 'd', 'new_values' => $new]);
    $a = $make('REGISTRATION_CREATED', ['competitor_id' => $this->me->uuid, 'series_id' => $series->uuid]);
    $b = $make('RESULT_RECORDED', ['registration_id' => $reg->uuid, 'score' => '1.00']);
    $unlinked = $make('REGISTRATION_CANCELLED', ['series_id' => $series->uuid]);
    $account = $make('USER_DEACTIVATED', ['competitor_id' => $this->me->uuid]);
    $before = AuditLog::query()->getQuery()->where('id', $a->id)->value('description');

    $migration = require base_path('database/migrations/2026_12_31_100000_add_subject_user_id_to_audit_logs.php');
    $migration->backfill();
    $migration->backfill();

    expect($a->refresh()->subject_user_id)->toBe($this->me->id)
        ->and($b->refresh()->subject_user_id)->toBe($this->me->id)
        ->and($unlinked->refresh()->subject_user_id)->toBeNull()
        ->and($account->refresh()->subject_user_id)->toBeNull()
        ->and(DB::table('audit_logs')->where('id', $a->id)->value('description'))->toBe($before);
    expect(fn () => $a->update(['description' => 'x']))->toThrow(ImmutableRecordException::class);
    expect(($this->history)($this->me)->json('data'))->toHaveCount(2);
});
