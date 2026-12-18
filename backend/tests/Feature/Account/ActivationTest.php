<?php

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Account\InvitationToken;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function invitation(array $state = [], ?User $user = null): array
{
    $user ??= User::factory()->invited()->create();
    $token = InvitationToken::generate();
    UserInvitation::create(array_merge([
        'user_id' => $user->id, 'token_hash' => InvitationToken::hash($token),
        'expires_at' => now()->addDays(7), 'created_by' => User::factory()->manager()->create()->id,
    ], $state));

    return [$user, $token];
}

function activate(string $token, string $password = 'un-mot-de-passe-long', ?string $confirmation = null)
{
    return test()->postJson('/api/v1/auth/activate', [
        'token' => $token, 'password' => $password, 'password_confirmation' => $confirmation ?? $password,
    ]);
}

it('activates an invited account, then allows login', function () {
    [$user, $token] = invitation();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'un-mot-de-passe-long'])
        ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Identifiants incorrects.');

    activate($token)->assertOk()->assertJsonPath('data.status', 'ACTIVE')->assertJsonMissingPath('data.password');
    $this->assertGuest('web');

    $user->refresh();
    expect($user->status)->toBe(UserStatus::Active)->and($user->email_verified_at)->toBeNull()
        ->and(UserInvitation::first()->accepted_at)->not->toBeNull();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'un-mot-de-passe-long'])->assertOk();
});

it('audits activation without password or token', function () {
    [$user, $token] = invitation();
    activate($token)->assertOk();

    $log = AuditLog::where('action', 'USER_ACTIVATED')->firstOrFail();
    expect($log->entity_id)->toBe($user->uuid)
        ->and(json_encode($log->toArray()))->not->toContain($token)->not->toContain('un-mot-de-passe-long');
});

it('refuses a token that is reused', function () {
    [, $token] = invitation();
    activate($token)->assertOk();

    activate($token, 'autre-mot-de-passe-long')->assertUnprocessable()->assertJsonPath('code', 'INVITATION_USED');
});

it('refuses an expired token', function () {
    [$user, $token] = invitation(['expires_at' => now()->subSecond()]);

    activate($token)->assertUnprocessable()->assertJsonPath('code', 'INVITATION_EXPIRED');
    expect($user->refresh()->status)->toBe(UserStatus::Invited);
});

it('refuses an unknown token without detail', function () {
    activate('inconnu')->assertUnprocessable()->assertJsonPath('code', 'INVITATION_INVALID');
});

it('does not reactivate a disabled account through an old invitation', function () {
    [$user, $token] = invitation(user: User::factory()->disabled()->create());

    activate($token)->assertUnprocessable()->assertJsonPath('code', 'INVITATION_INVALID');
    expect($user->refresh()->status)->toBe(UserStatus::Disabled);
});

it('enforces 12 characters minimum without complexity rules and requires confirmation', function () {
    [, $token] = invitation();

    activate($token, 'court')->assertUnprocessable()->assertJsonValidationErrors('password');
    activate($token, 'un-mot-de-passe-long', 'different')->assertUnprocessable()->assertJsonValidationErrors('password');
    activate($token, 'aaaaaaaaaaaa')->assertOk();
});

it('throttles public activation attempts', function () {
    config(['account.throttle.activation_per_minute' => 3]);

    foreach (range(1, 3) as $i) {
        activate('inconnu')->assertUnprocessable();
    }
    activate('inconnu')->assertStatus(429);
});
