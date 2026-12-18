<?php

use App\Enums\LoginEventType;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function login(string $email, string $password, string $ip = '203.0.113.10')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password]);
}

it('sets a csrf cookie for the SPA', function () {
    $this->get('/api/v1/auth/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');
});

it('logs in an active user and exposes /me without sensitive fields', function () {
    $user = User::factory()->create(['email' => 'Jean@Example.test']);

    login('JEAN@example.test', 'mot-de-passe-test-12')
        ->assertOk()
        ->assertJsonPath('data.id', $user->uuid)
        ->assertJsonPath('data.role', 'COMPETITOR')
        ->assertJsonMissingPath('data.password');

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'jean@example.test')
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.password_hash');

    expect(LoginLog::first())
        ->event_type->toBe(LoginEventType::Success)
        ->user_id->toBe($user->id);
});

it('rejects a wrong password with a generic message and logs the failure', function () {
    $user = User::factory()->create();

    login($user->email, 'mauvais-mot-de-passe')
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Identifiants incorrects.');

    $log = LoginLog::first();
    expect($log->event_type)->toBe(LoginEventType::Failure)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->ip_address)->toBe('203.0.113.10');
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('rejects an unknown account without identifying it', function () {
    login('inconnu@example.test', 'mot-de-passe-test-12')->assertUnprocessable();

    expect(LoginLog::first())->user_id->toBeNull()->email_attempted->toBe('inconnu@example.test');
});

it('refuses invited and disabled accounts with the same response', function (string $state) {
    $user = User::factory()->{$state}()->create(['password' => 'mot-de-passe-test-12']);

    login($user->email, 'mot-de-passe-test-12')
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Identifiants incorrects.');
    $this->getJson('/api/v1/me')->assertUnauthorized();
})->with(['invited', 'disabled']);

it('never stores the password in the login log', function () {
    $user = User::factory()->create();
    login($user->email, 'secret-tres-specifique-123');

    expect(json_encode(LoginLog::all()->toArray()))->not->toContain('secret-tres-specifique-123');
});

it('validates the payload', function () {
    $this->postJson('/api/v1/auth/login', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
});

it('logs out and invalidates the session', function () {
    $user = User::factory()->create();
    login($user->email, 'mot-de-passe-test-12')->assertOk();

    $this->postJson('/api/v1/auth/logout')->assertNoContent();
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('denies private routes to guests', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
});

it('logs out a session once the account is disabled', function () {
    $user = User::factory()->create();
    login($user->email, 'mot-de-passe-test-12')->assertOk();

    $user->update(['status' => 'DISABLED']);
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('expires sessions after the role-specific inactivity delay', function (string $role, int $minutes) {
    $user = $role === 'manager' ? User::factory()->manager()->create() : User::factory()->create();
    login($user->email, 'mot-de-passe-test-12')->assertOk();

    $this->travel($minutes - 1)->minutes();
    $this->getJson('/api/v1/me')->assertOk();

    $this->travel($minutes + 1)->minutes();
    $this->getJson('/api/v1/me')->assertUnauthorized();
})->with([['manager', 30], ['competitor', 120]]);
