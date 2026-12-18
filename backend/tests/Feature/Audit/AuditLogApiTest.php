<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function auditEntry(?User $actor, string $action, string $type = 'user', string $id = 'abc', array $attrs = []): AuditLog
{
    $log = AuditLog::create([
        'actor_id' => $actor?->id, 'action' => $action, 'entity_type' => $type, 'entity_id' => $id,
        'description' => 'Description '.$action, 'old_values' => ['a' => 1], 'new_values' => ['a' => 2],
    ]);
    if (isset($attrs['created_at'])) {
        AuditLog::query()->getQuery()->where('id', $log->id)->update(['created_at' => $attrs['created_at']]);
    }

    return $log->refresh();
}

it('refuses competitors and anonymous users on every audit endpoint', function () {
    $log = auditEntry(null, 'X');
    $competitor = User::factory()->create();

    $this->actingAs($competitor)->getJson('/api/v1/audit-logs')->assertForbidden();
    $this->actingAs($competitor)->getJson('/api/v1/audit-logs/'.$log->uuid)->assertForbidden();
    $this->actingAs($competitor)->getJson('/api/v1/audit-logs/actions')->assertForbidden();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/audit-logs')->assertUnauthorized();
});

it('lists the journal for sports management, newest first, with the system actor', function () {
    $manager = User::factory()->manager()->create();
    auditEntry($manager, 'A_ONE');
    auditEntry(null, 'B_TWO');

    $response = $this->actingAs($manager)->getJson('/api/v1/audit-logs')->assertOk();
    $response->assertJsonCount(2, 'data')->assertJsonPath('data.0.action', 'B_TWO')->assertJsonPath('data.0.actor', null)
        ->assertJsonPath('data.1.actor.id', $manager->uuid)->assertJsonPath('data.1.old_values.a', 1)
        ->assertJsonStructure(['data' => [['id', 'actor', 'action', 'entity_type', 'entity_id', 'description', 'old_values', 'new_values', 'created_at']], 'links', 'meta']);
});

it('filters by actor, system, action, target and Paris-time period', function () {
    $manager = User::factory()->manager()->create();
    $other = User::factory()->manager()->create();
    auditEntry($manager, 'ONE', 'news', 'n1', ['created_at' => '2026-03-10 22:30:00']); // 23:30 Paris
    auditEntry($other, 'TWO', 'series', 's1', ['created_at' => '2026-03-11 10:00:00']);
    auditEntry(null, 'THREE', 'news', 'n2', ['created_at' => '2026-03-12 10:00:00']);
    $get = fn (string $q) => $this->actingAs($manager)->getJson('/api/v1/audit-logs?'.$q);

    $get('actor='.$manager->uuid)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'ONE');
    $get('actor=system')->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'THREE');
    $get('actor='.fake()->uuid())->assertJsonCount(0, 'data');
    $get('action=TWO')->assertJsonCount(1, 'data');
    $get('entity_type=news')->assertJsonCount(2, 'data');
    $get('entity_type=news&entity_id=n2')->assertJsonCount(1, 'data');
    $get('from=2026-03-11&to=2026-03-11')->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'TWO');
    $get('from=2026-03-12')->assertJsonCount(1, 'data');
    $get('from=2026-03-12&to=2026-03-01')->assertUnprocessable();
    $get('per_page=1')->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 3);
    $get('per_page=500')->assertUnprocessable();
});

it('displays timestamps in Europe/Paris with their offset', function () {
    $manager = User::factory()->manager()->create();
    $log = auditEntry(null, 'T', attrs: ['created_at' => '2026-07-01 10:00:00']);

    $this->actingAs($manager)->getJson('/api/v1/audit-logs/'.$log->uuid)->assertOk()
        ->assertJsonPath('data.created_at', fn ($v) => str_ends_with($v, '+02:00') || str_ends_with($v, '+01:00'));
});

it('shows one entry, 404 when unknown, and lists known actions', function () {
    $manager = User::factory()->manager()->create();
    $log = auditEntry($manager, 'B');
    auditEntry($manager, 'A');
    auditEntry($manager, 'A');

    $this->actingAs($manager)->getJson('/api/v1/audit-logs/'.$log->uuid)->assertOk()->assertJsonPath('data.new_values.a', 2);
    $this->actingAs($manager)->getJson('/api/v1/audit-logs/'.fake()->uuid())->assertNotFound();
    $this->actingAs($manager)->getJson('/api/v1/audit-logs/actions')->assertOk()->assertExactJson(['data' => ['A', 'B']]);
});

it('exposes no write endpoint', function () {
    $manager = User::factory()->manager()->create();
    $log = auditEntry(null, 'X');

    $this->actingAs($manager)->postJson('/api/v1/audit-logs', [])->assertStatus(405);
    $this->actingAs($manager)->patchJson('/api/v1/audit-logs/'.$log->uuid, [])->assertStatus(405);
    $this->actingAs($manager)->putJson('/api/v1/audit-logs/'.$log->uuid, [])->assertStatus(405);
    $this->actingAs($manager)->deleteJson('/api/v1/audit-logs/'.$log->uuid)->assertStatus(405);
    expect(AuditLog::count())->toBe(1);
});

it('records a completed password reset in the journal without secrets', function () {
    $user = User::factory()->create();
    $token = Password::broker()->createToken($user);

    $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'N0uveau-Mot-De-Passe!', 'password_confirmation' => 'N0uveau-Mot-De-Passe!'])->assertSuccessful();

    $log = AuditLog::where('action', 'PASSWORD_RESET_COMPLETED')->sole();
    expect($log->actor_id)->toBe($user->id)->and($log->entity_id)->toBe($user->uuid)
        ->and(json_encode($log->toArray()))->not->toContain($token)->not->toContain('N0uveau');
});

it('lets the audit trail record system actions', function () {
    app(AuditTrail::class)->recordSystem('AUTO', 'competition', 'c1', 'Action automatique');

    expect(AuditLog::sole()->actor_id)->toBeNull();
});
