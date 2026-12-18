<?php

use App\Contracts\CompetitionCancellationHandler;
use App\Contracts\CompetitionCompletionInspector;
use App\Contracts\CompetitionHistoryInspector;
use App\Contracts\CompetitionRegistrationInspector;
use App\Enums\CompetitionStatus;
use App\Models\AuditLog;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $range = ShootingRange::factory()->create();
    $this->discipline = Discipline::factory()->create();
    $this->make = function (CompetitionStatus $status = CompetitionStatus::Draft, bool $withDiscipline = true) use ($season, $range) {
        $competition = Competition::factory()->status($status)->create([
            'shooting_range_id' => $range->id, 'sport_season_id' => $season->id,
            'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
        ]);
        $withDiscipline && CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => $this->discipline->id]);

        return $competition;
    };
    $this->change = fn (Competition $c, CompetitionStatus|string $to) => $this->actingAs($this->manager)
        ->postJson("/api/v1/competitions/{$c->uuid}/status", ['status' => $to instanceof CompetitionStatus ? $to->value : $to]);
});

$allowed = [
    'DRAFT' => ['PUBLISHED', 'CANCELLED'],
    'PUBLISHED' => ['REGISTRATIONS_OPEN', 'DRAFT', 'CANCELLED'],
    'REGISTRATIONS_OPEN' => ['REGISTRATIONS_CLOSED', 'CANCELLED'],
    'REGISTRATIONS_CLOSED' => ['REGISTRATIONS_OPEN', 'FINISHED', 'CANCELLED'],
    'FINISHED' => [],
    'CANCELLED' => [],
];

it('applies exactly the validated transition matrix', function () use ($allowed) {
    foreach (CompetitionStatus::cases() as $from) {
        foreach (CompetitionStatus::cases() as $to) {
            $competition = ($this->make)($from);
            $response = ($this->change)($competition, $to);

            if (in_array($to->value, $allowed[$from->value], true)) {
                $response->assertOk()->assertJsonPath('data.status', $to->value);
                expect($competition->fresh()->status)->toBe($to);
            } else {
                $response->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_TRANSITION_NOT_ALLOWED');
                expect($competition->fresh()->status)->toBe($from);
            }
        }
    }
    expect(CompetitionStatus::Finished->canTransitionTo(CompetitionStatus::Cancelled))->toBeFalse();
});

it('rejects invalid status values and unauthorized users', function () {
    $competition = ($this->make)();

    $this->postJson("/api/v1/competitions/{$competition->uuid}/status", ['status' => 'PUBLISHED'])->assertUnauthorized();
    ($this->change)($competition, 'NOPE')->assertUnprocessable()->assertJsonValidationErrors('status');
    foreach (['status' => ['status' => 'PUBLISHED'], 'archive' => [], 'unarchive' => []] as $path => $body) {
        $this->actingAs($this->competitor)->postJson("/api/v1/competitions/{$competition->uuid}/{$path}", $body)->assertForbidden();
    }
    $this->actingAs($this->competitor)->deleteJson("/api/v1/competitions/{$competition->uuid}")->assertForbidden();
    expect($competition->fresh()->status)->toBe(CompetitionStatus::Draft);
});

it('requires a discipline to publish and keeps drafts invisible to competitors', function () {
    $competition = ($this->make)(CompetitionStatus::Draft, false);

    ($this->change)($competition, CompetitionStatus::Published)->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_PUBLISH_REQUIRES_DISCIPLINE');
    $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$competition->uuid}")->assertNotFound();

    CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => $this->discipline->id]);
    ($this->change)($competition, CompetitionStatus::Published)->assertOk();
    $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$competition->uuid}")->assertOk();

    ($this->change)($competition, CompetitionStatus::Draft)->assertOk();
    $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$competition->uuid}")->assertNotFound();
    $this->actingAs($this->competitor)->getJson('/api/v1/competitions')->assertJsonCount(0, 'data');
});

it('refuses to go back to draft once registrations exist', function () {
    $this->app->bind(CompetitionRegistrationInspector::class, fn () => new class implements CompetitionRegistrationInspector
    {
        public function hasRegistrations(Competition $competition): bool
        {
            return true;
        }
    });
    $competition = ($this->make)(CompetitionStatus::Published);

    ($this->change)($competition, CompetitionStatus::Draft)->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DRAFT_HAS_REGISTRATIONS');
    ($this->change)($competition, CompetitionStatus::RegistrationsOpen)->assertOk();
});

it('enforces the completion extension point for FINISHED', function () {
    $this->app->bind(CompetitionCompletionInspector::class, fn () => new class implements CompetitionCompletionInspector
    {
        public function unmetCondition(Competition $competition): ?string
        {
            return 'COMPETITION_FINISH_CONDITIONS_UNMET';
        }
    });
    $competition = ($this->make)(CompetitionStatus::RegistrationsClosed);

    ($this->change)($competition, CompetitionStatus::Finished)->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_FINISH_CONDITIONS_UNMET');
    expect($competition->fresh()->status)->toBe(CompetitionStatus::RegistrationsClosed);
});

it('does not change status automatically from dates', function () {
    $this->travelTo(now()->setDate(2030, 1, 1));
    $competition = ($this->make)(CompetitionStatus::RegistrationsOpen);

    $this->actingAs($this->manager)->getJson("/api/v1/competitions/{$competition->uuid}")->assertJsonPath('data.status', 'REGISTRATIONS_OPEN');
});

it('cancels while keeping data, calls the cancellation hook and audits', function () {
    $called = new ArrayObject;
    $this->app->bind(CompetitionCancellationHandler::class, fn () => new class($called) implements CompetitionCancellationHandler
    {
        public function __construct(private ArrayObject $called) {}

        public function cancel(User $actor, Competition $competition): void
        {
            $this->called->append($competition->uuid);
        }
    });
    $competition = ($this->make)(CompetitionStatus::RegistrationsOpen);

    ($this->change)($competition, CompetitionStatus::Cancelled)->assertOk()->assertJsonPath('data.status', 'CANCELLED');

    expect($called->getArrayCopy())->toBe([$competition->uuid])
        ->and(Competition::whereKey($competition->id)->exists())->toBeTrue()
        ->and(CompetitionDiscipline::where('competition_id', $competition->id)->count())->toBe(1);
    $log = AuditLog::where('action', 'COMPETITION_CANCELLED')->sole();
    expect($log->actor_id)->toBe($this->manager->id)->and($log->old_values)->toBe(['status' => 'REGISTRATIONS_OPEN'])->and($log->new_values)->toBe(['status' => 'CANCELLED']);
    $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$competition->uuid}")->assertOk()->assertJsonPath('data.status', 'CANCELLED');
});

it('audits every status change with old and new values and nothing on refusal', function () {
    $competition = ($this->make)();

    ($this->change)($competition, CompetitionStatus::Published)->assertOk();
    ($this->change)($competition, CompetitionStatus::RegistrationsOpen)->assertOk();
    ($this->change)($competition, CompetitionStatus::Draft)->assertUnprocessable();

    expect(AuditLog::where('action', 'COMPETITION_PUBLISHED')->sole()->new_values)->toBe(['status' => 'PUBLISHED']);
    $changed = AuditLog::where('action', 'COMPETITION_STATUS_CHANGED')->sole();
    expect($changed->old_values)->toBe(['status' => 'PUBLISHED'])->and($changed->new_values)->toBe(['status' => 'REGISTRATIONS_OPEN'])
        ->and(AuditLog::where('entity_id', $competition->uuid)->count())->toBe(2);
});

it('archives only final competitions, reversibly, and hides them from competitors', function () {
    $draft = ($this->make)();
    $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$draft->uuid}/archive")->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_ARCHIVE_NOT_ALLOWED');
    $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$draft->uuid}/unarchive")->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_NOT_ARCHIVED');

    foreach ([CompetitionStatus::Finished, CompetitionStatus::Cancelled] as $status) {
        $competition = ($this->make)($status);
        $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$competition->uuid}/archive")->assertOk()->assertJsonPath('data.can_unarchive', true);
        $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$competition->uuid}/archive")->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_ALREADY_ARCHIVED');
        $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$competition->uuid}")->assertNotFound();
        $this->actingAs($this->manager)->getJson("/api/v1/competitions/{$competition->uuid}")->assertOk();

        $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$competition->uuid}/unarchive")->assertOk()->assertJsonPath('data.archived_at', null);
        $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$competition->uuid}")->assertOk();
    }

    expect(AuditLog::where('action', 'COMPETITION_ARCHIVED')->count())->toBe(2)->and(AuditLog::where('action', 'COMPETITION_UNARCHIVED')->count())->toBe(2);
});

it('deletes only a clean draft and audits it', function () {
    $draft = ($this->make)();
    $this->actingAs($this->manager)->deleteJson("/api/v1/competitions/{$draft->uuid}")->assertNoContent();
    expect(Competition::whereKey($draft->id)->exists())->toBeFalse()->and(CompetitionDiscipline::where('competition_id', $draft->id)->exists())->toBeFalse();
    expect(AuditLog::where('action', 'COMPETITION_DELETED')->sole()->entity_id)->toBe($draft->uuid);

    foreach ([CompetitionStatus::Published, CompetitionStatus::Cancelled, CompetitionStatus::Finished] as $status) {
        $competition = ($this->make)($status);
        $this->actingAs($this->manager)->deleteJson("/api/v1/competitions/{$competition->uuid}")->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DELETE_NOT_ALLOWED');
        expect(Competition::whereKey($competition->id)->exists())->toBeTrue();
    }
});

it('refuses to delete a draft with registrations or history', function (string $contract, string $method) {
    $this->app->bind($contract, fn () => new class($method) implements CompetitionHistoryInspector, CompetitionRegistrationInspector
    {
        public function __construct(private string $method) {}

        public function hasRegistrations(Competition $competition): bool
        {
            return $this->method === 'hasRegistrations';
        }

        public function hasHistory(Competition $competition): bool
        {
            return $this->method === 'hasHistory';
        }
    });
    $draft = ($this->make)();

    $this->actingAs($this->manager)->deleteJson("/api/v1/competitions/{$draft->uuid}")->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_DELETE_NOT_ALLOWED');
    $this->actingAs($this->manager)->getJson("/api/v1/competitions/{$draft->uuid}")->assertJsonPath('data.can_delete', false);
})->with([
    [CompetitionRegistrationInspector::class, 'hasRegistrations'],
    [CompetitionHistoryInspector::class, 'hasHistory'],
]);

it('exposes allowed actions to the management only', function () {
    $competition = ($this->make)(CompetitionStatus::Published);

    $this->actingAs($this->manager)->getJson("/api/v1/competitions/{$competition->uuid}")
        ->assertJsonPath('data.allowed_transitions', ['REGISTRATIONS_OPEN', 'DRAFT', 'CANCELLED'])->assertJsonPath('data.can_delete', false);
    $this->actingAs($this->competitor)->getJson("/api/v1/competitions/{$competition->uuid}")->assertJsonMissingPath('data.allowed_transitions');
});

it('locks the competition row and rereads its state inside the transaction', function () {
    $competition = ($this->make)(CompetitionStatus::Published);
    $locks = 0;
    DB::listen(function ($query) use (&$locks) {
        preg_match('/from `competitions`.* for update/i', $query->sql) && $locks++;
    });
    $stale = Competition::find($competition->id);
    Competition::whereKey($competition->id)->update(['status' => CompetitionStatus::Cancelled->value]);

    $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$stale->uuid}/status", ['status' => 'REGISTRATIONS_OPEN'])
        ->assertUnprocessable()->assertJsonPath('code', 'COMPETITION_TRANSITION_NOT_ALLOWED');
    expect($locks)->toBeGreaterThanOrEqual(1)->and($competition->fresh()->status)->toBe(CompetitionStatus::Cancelled);
});
