<?php

use App\Contracts\CompetitorDeactivationHandler;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Account\ManagerGuard;
use App\Services\CompetitorDeactivationHooks;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function putSession(User $user): void
{
    DB::table('sessions')->insert([
        'id' => 'sess-'.$user->id, 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
        'user_agent' => 'test', 'payload' => '', 'last_activity' => time(),
    ]);
}

it('restricts every account management route to sports management', function () {
    $competitor = User::factory()->create();
    $other = User::factory()->create();

    $this->getJson('/api/v1/users')->assertUnauthorized();

    foreach ([
        ['getJson', '/api/v1/users'],
        ['getJson', "/api/v1/users/{$other->uuid}"],
        ['patchJson', "/api/v1/users/{$other->uuid}"],
        ['postJson', "/api/v1/users/{$other->uuid}/deactivate"],
        ['postJson', "/api/v1/users/{$other->uuid}/reactivate"],
    ] as [$method, $url]) {
        $this->actingAs($competitor)->{$method}($url)->assertForbidden();
    }
});

it('lists, filters, searches and paginates accounts', function () {
    $manager = User::factory()->manager()->create(['last_name' => 'Zed']);
    User::factory()->create(['last_name' => 'Martin', 'license_number' => '99887766']);
    User::factory()->disabled()->create(['last_name' => 'Morel']);
    User::factory()->count(3)->create();

    $this->actingAs($manager)->getJson('/api/v1/users?status=DISABLED')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.last_name', 'Morel');
    $this->actingAs($manager)->getJson('/api/v1/users?q=99887766')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.password');
    $this->actingAs($manager)->getJson('/api/v1/users?role=SPORTS_MANAGEMENT')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($manager)->getJson('/api/v1/users?per_page=2')
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 6);
    $this->actingAs($manager)->getJson('/api/v1/users?status=BAD')->assertUnprocessable();
});

it('shows an account and returns 404 for an unknown one', function () {
    $manager = User::factory()->manager()->create();
    $user = User::factory()->create();

    $this->actingAs($manager)->getJson("/api/v1/users/{$user->uuid}")
        ->assertOk()->assertJsonPath('data.id', $user->uuid)->assertJsonPath('data.license_number', $user->license_number);
    $this->actingAs($manager)->getJson('/api/v1/users/'.fake()->uuid())->assertNotFound();
});

it('updates management-only fields and audits old and new values', function () {
    $manager = User::factory()->manager()->create();
    $user = User::factory()->create(['license_number' => '111', 'birth_date' => '1990-01-02', 'sex' => 'M']);

    $this->actingAs($manager)->patchJson("/api/v1/users/{$user->uuid}", [
        'license_number' => '222', 'birth_date' => '1991-03-04', 'sex' => 'F', 'phone' => '0102030405',
    ])->assertOk()->assertJsonPath('data.license_number', '222')->assertJsonPath('data.sex', 'F');

    $log = AuditLog::where('action', 'USER_UPDATED')->sole();
    expect($log->actor_id)->toBe($manager->id)
        ->and($log->entity_id)->toBe($user->uuid)
        ->and($log->old_values)->toMatchArray(['license_number' => '111', 'birth_date' => '1990-01-02', 'sex' => 'M'])
        ->and($log->new_values)->toMatchArray(['license_number' => '222', 'birth_date' => '1991-03-04', 'sex' => 'F']);
});

it('does not audit a no-op update and ignores email changes', function () {
    $manager = User::factory()->manager()->create();
    $user = User::factory()->create(['email' => 'keep@example.test']);

    $this->actingAs($manager)->patchJson("/api/v1/users/{$user->uuid}", [
        'last_name' => $user->last_name, 'email' => 'other@example.test',
    ])->assertOk();

    expect(AuditLog::count())->toBe(0)->and($user->fresh()->email)->toBe('keep@example.test');
});

it('keeps competitor sports data mandatory', function () {
    $manager = User::factory()->manager()->create();
    $user = User::factory()->create();

    $this->actingAs($manager)->patchJson("/api/v1/users/{$user->uuid}", ['license_number' => null])
        ->assertUnprocessable()->assertJsonValidationErrors('license_number');

    $other = User::factory()->manager()->create();
    $this->actingAs($manager)->patchJson("/api/v1/users/{$other->uuid}", ['role' => 'COMPETITOR'])
        ->assertUnprocessable()->assertJsonValidationErrors(['license_number', 'birth_date', 'sex']);
});

it('changes a role, audits it and revokes the account sessions', function () {
    $manager = User::factory()->manager()->create();
    $user = User::factory()->create();
    putSession($user);

    $this->actingAs($manager)->patchJson("/api/v1/users/{$user->uuid}", ['role' => 'SPORTS_MANAGEMENT'])
        ->assertOk()->assertJsonPath('data.role', 'SPORTS_MANAGEMENT');

    $log = AuditLog::where('action', 'USER_ROLE_CHANGED')->sole();
    expect($log->old_values)->toBe(['role' => 'COMPETITOR'])->and($log->new_values)->toBe(['role' => 'SPORTS_MANAGEMENT']);
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
});

it('refuses to change one\'s own role', function () {
    $manager = User::factory()->manager()->create();
    $other = User::factory()->manager()->create();

    $this->actingAs($manager)->patchJson("/api/v1/users/{$manager->uuid}", [
        'role' => 'COMPETITOR', 'license_number' => '1', 'birth_date' => '1990-01-01', 'sex' => 'M',
    ])->assertUnprocessable()->assertJsonValidationErrors('role');
    expect($other->fresh()->isSportsManagement())->toBeTrue();
});

it('guards the last active manager when the remaining state has no active manager', function () {
    $only = User::factory()->manager()->create();
    $guard = app(ManagerGuard::class);

    DB::transaction(function () use ($guard, $only) {
        $locked = $guard->lock($only);
        $locked->get($only->id)->status = UserStatus::Disabled;
        expect(fn () => $guard->assertManagerRemains($locked, 'status'))->toThrow(ValidationException::class);
    });

    $other = User::factory()->manager()->create();
    DB::transaction(function () use ($guard, $only, $other) {
        $locked = $guard->lock($only);
        $locked->get($only->id)->status = UserStatus::Disabled;
        $guard->assertManagerRemains($locked, 'status');
        expect($locked->has($other->id))->toBeTrue();
    });
});

it('deactivates a competitor, revokes sessions, runs the hook and audits', function () {
    $handled = [];
    $handler = new class($handled) implements CompetitorDeactivationHandler
    {
        public function __construct(public array &$handled) {}

        public function handle(User $competitor, User $actor): void
        {
            $this->handled[] = $competitor->uuid;
        }
    };
    app()->instance('test.handler', $handler);
    app()->tag('test.handler', CompetitorDeactivationHooks::TAG);

    $manager = User::factory()->manager()->create();
    $user = User::factory()->create();
    putSession($user);

    $this->actingAs($manager)->postJson("/api/v1/users/{$user->uuid}/deactivate")
        ->assertOk()->assertJsonPath('data.status', 'DISABLED');

    expect($user->fresh()->status)->toBe(UserStatus::Disabled)
        ->and($handled)->toBe([$user->uuid])
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(AuditLog::where('action', 'USER_DEACTIVATED')->where('entity_id', $user->uuid)->count())->toBe(1);

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'mot-de-passe-test-12'])->assertUnprocessable();
});

it('rolls back the deactivation when the extension hook fails', function () {
    app()->bind('failing.handler', fn () => new class implements CompetitorDeactivationHandler
    {
        public function handle(User $competitor, User $actor): void
        {
            throw new RuntimeException('échec');
        }
    });
    app()->tag('failing.handler', CompetitorDeactivationHooks::TAG);

    $manager = User::factory()->manager()->create();
    $user = User::factory()->create();

    $this->actingAs($manager)->postJson("/api/v1/users/{$user->uuid}/deactivate")->assertServerError();
    expect($user->fresh()->isActive())->toBeTrue()->and(AuditLog::count())->toBe(0);
});

it('refuses invalid deactivation transitions and self-deactivation', function () {
    $manager = User::factory()->manager()->create();
    User::factory()->manager()->create();
    $invited = User::factory()->invited()->create();
    $disabled = User::factory()->disabled()->create();

    foreach ([$invited, $disabled, $manager] as $target) {
        $this->actingAs($manager)->postJson("/api/v1/users/{$target->uuid}/deactivate")
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }
});

it('lets a manager deactivate another manager while one remains', function () {
    $a = User::factory()->manager()->create();
    $b = User::factory()->manager()->create();

    $this->actingAs($a)->postJson("/api/v1/users/{$b->uuid}/deactivate")->assertOk();
    $this->actingAs($a)->postJson("/api/v1/users/{$a->uuid}/deactivate")->assertUnprocessable();
    expect(User::where('role', 'SPORTS_MANAGEMENT')->where('status', 'ACTIVE')->count())->toBe(1);
});

it('locks the target and active managers with FOR UPDATE inside a transaction', function () {
    $manager = User::factory()->manager()->create();
    $user = User::factory()->create();
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    $this->actingAs($manager)->postJson("/api/v1/users/{$user->uuid}/deactivate")->assertOk();

    expect(collect($queries)->contains(fn ($sql) => str_contains($sql, 'from `users`') && str_contains($sql, 'order by `id`') && str_contains($sql, 'for update')))->toBeTrue();
});

it('reactivates a disabled account and audits it', function () {
    $manager = User::factory()->manager()->create();
    $user = User::factory()->disabled()->create();

    $this->actingAs($manager)->postJson("/api/v1/users/{$user->uuid}/reactivate")
        ->assertOk()->assertJsonPath('data.status', 'ACTIVE');

    expect(AuditLog::where('action', 'USER_REACTIVATED')->where('entity_id', $user->uuid)->count())->toBe(1);
    $this->actingAs($manager)->postJson("/api/v1/users/{$user->uuid}/reactivate")->assertUnprocessable();
    $invited = User::factory()->invited()->create();
    $this->actingAs($manager)->postJson("/api/v1/users/{$invited->uuid}/reactivate")->assertUnprocessable();
});
