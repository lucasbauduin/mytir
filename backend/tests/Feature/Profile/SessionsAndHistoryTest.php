<?php

use App\Enums\LoginEventType;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function addSession(User $user, string $id, ?string $ua = null, ?int $at = null): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $user->id, 'ip_address' => '203.0.113.5', 'user_agent' => $ua,
        'payload' => 'secret-payload', 'last_activity' => $at ?? time(),
    ]);
}

it('lists only the user\'s own sessions without exposing real identifiers', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $currentId = str_repeat('c', 40);
    useSession($currentId);
    addSession($user, $currentId, 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit Chrome/120 Safari/537', time());
    addSession($user, 'old-session', 'Mozilla/5.0 (X11; Linux x86_64) Gecko/20100101 Firefox/120.0', time() - 600);
    addSession($other, 'foreign-session');

    $response = $this->actingAs($user)->getJson('/api/v1/me/sessions')->assertOk()->assertJsonCount(2, 'data');

    $response->assertJsonPath('data.0.current', true)->assertJsonPath('data.0.device_label', 'Chrome sur macOS')
        ->assertJsonPath('data.1.current', false)->assertJsonPath('data.1.device_label', 'Firefox sur Linux');
    expect($response->getContent())->not->toContain($currentId)->not->toContain('old-session')
        ->not->toContain('foreign-session')->not->toContain('secret-payload');
});

it('revokes one of the user\'s own sessions', function () {
    $user = User::factory()->create();
    addSession($user, 'old-session');
    $handle = $this->actingAs($user)->getJson('/api/v1/me/sessions')->json('data.0.id');

    $this->deleteJson('/api/v1/me/sessions/'.$handle)->assertNoContent();

    expect(DB::table('sessions')->where('id', 'old-session')->exists())->toBeFalse();
    $this->deleteJson('/api/v1/me/sessions/'.$handle)->assertNotFound();
});

it('cannot revoke another user\'s session nor the current one', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    addSession($other, 'foreign-session');
    $currentId = str_repeat('c', 40);
    useSession($currentId);
    addSession($user, $currentId);

    $foreignHandle = $this->actingAs($other)->getJson('/api/v1/me/sessions')->json('data.0.id');
    $this->actingAs($user)->deleteJson('/api/v1/me/sessions/'.$foreignHandle)->assertNotFound();
    $this->deleteJson('/api/v1/me/sessions/'.$this->getJson('/api/v1/me/sessions')->json('data.0.id'))->assertNotFound();
    $this->deleteJson('/api/v1/me/sessions/'.hash('sha256', $currentId))->assertNotFound();

    expect(DB::table('sessions')->whereIn('id', ['foreign-session', $currentId])->count())->toBe(2);
});

it('revokes every other session after reauthentication and keeps the current and foreign ones', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $currentId = str_repeat('c', 40);
    useSession($currentId, ['reauthenticated_at' => now()->timestamp]);
    addSession($user, $currentId);
    addSession($user, 'a');
    addSession($user, 'b');
    addSession($other, 'foreign');

    $this->actingAs($user)->deleteJson('/api/v1/me/sessions')->assertOk()->assertJsonPath('revoked', 2);

    expect(DB::table('sessions')->pluck('id')->sort()->values()->all())->toBe(collect([$currentId, 'foreign'])->sort()->values()->all());
});

it('shows a user only their own login history, newest first and paginated', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    foreach (range(1, 3) as $i) {
        LoginLog::create([
            'user_id' => $user->id, 'email_attempted' => $user->email, 'ip_address' => '203.0.113.'.$i,
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Edg/120', 'event_type' => $i === 2 ? LoginEventType::Failure : LoginEventType::Success,
            'created_at' => now()->subMinutes(10 - $i),
        ]);
    }
    LoginLog::create(['user_id' => $other->id, 'email_attempted' => $other->email, 'ip_address' => '198.51.100.9', 'event_type' => LoginEventType::Success]);
    LoginLog::create(['user_id' => null, 'email_attempted' => 'inconnu@example.test', 'ip_address' => '198.51.100.10', 'event_type' => LoginEventType::Failure]);

    $response = $this->actingAs($user)->getJson('/api/v1/me/login-history?per_page=2')->assertOk()
        ->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 3)
        ->assertJsonPath('data.0.ip_address', '203.0.113.3')->assertJsonPath('data.0.device_label', 'Edge sur Windows')
        ->assertJsonPath('data.1.event_type', 'FAILURE');

    expect($response->getContent())->not->toContain('198.51.100')->not->toContain('email_attempted');
    $this->getJson('/api/v1/me/login-history?per_page=500')->assertUnprocessable();
});
