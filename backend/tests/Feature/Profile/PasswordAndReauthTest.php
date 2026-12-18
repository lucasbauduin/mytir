<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function passwordPayload(string $current = 'mot-de-passe-test-12', string $new = 'nouveau-mot-de-passe-long'): array
{
    return ['current_password' => $current, 'password' => $new, 'password_confirmation' => $new];
}

it('changes the password with the current one, keeps the current session and revokes the others', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $current = str_repeat('c', 40);
    useSession($current);
    foreach ([[$user, $current], [$user, 'other-1'], [$user, 'other-2'], [$other, 'foreign']] as [$owner, $id]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
    }

    $this->actingAs($user)->postJson('/api/v1/me/password', passwordPayload())->assertOk();

    expect(DB::table('sessions')->pluck('id')->sort()->values()->all())->toBe(collect([$current, 'foreign'])->sort()->values()->all());
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'nouveau-mot-de-passe-long'])->assertOk();

    $log = AuditLog::where('action', 'PASSWORD_CHANGED')->sole();
    expect(json_encode($log->toArray()))->not->toContain('nouveau-mot-de-passe-long')->not->toContain('mot-de-passe-test-12');
});

it('refuses a wrong current password, a short, identical or unconfirmed new password', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/me/password', passwordPayload('faux-mot-de-passe-1'))
        ->assertUnprocessable()->assertJsonValidationErrors('current_password');
    $this->actingAs($user)->postJson('/api/v1/me/password', passwordPayload(new: 'court'))
        ->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->actingAs($user)->postJson('/api/v1/me/password', passwordPayload(new: 'mot-de-passe-test-12'))
        ->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->actingAs($user)->postJson('/api/v1/me/password', ['current_password' => 'mot-de-passe-test-12', 'password' => 'nouveau-mot-de-passe-long'])
        ->assertUnprocessable()->assertJsonValidationErrors('password');
    expect(AuditLog::where('action', 'PASSWORD_CHANGED')->count())->toBe(0);
});

it('throttles repeated wrong passwords on a sensitive endpoint', function () {
    $user = User::factory()->create();
    foreach (range(1, 5) as $_) {
        $this->actingAs($user)->postJson('/api/v1/auth/reauthenticate', ['password' => 'faux-mot-de-passe-1'])->assertUnprocessable();
    }
    $this->actingAs($user)->postJson('/api/v1/auth/reauthenticate', ['password' => 'mot-de-passe-test-12'])
        ->assertStatus(429)->assertHeader('Retry-After');
});

it('guards sensitive operations behind a recent password confirmation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/me/email-change', ['email' => 'neuf@example.test'])
        ->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');
    $this->actingAs($user)->deleteJson('/api/v1/me/sessions')->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');

    $this->actingAs($user)->postJson('/api/v1/auth/reauthenticate', ['password' => 'faux-mot-de-passe-1'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/reauthenticate', ['password' => 'mot-de-passe-test-12'])->assertNoContent();
    $this->deleteJson('/api/v1/me/sessions')->assertOk();

    $this->travel(11)->minutes();
    $this->actingAs($user)->deleteJson('/api/v1/me/sessions')->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('counts a fresh login as a confirmation', function () {
    $user = User::factory()->create();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'mot-de-passe-test-12'])->assertOk();
    $this->deleteJson('/api/v1/me/sessions')->assertOk();
});
