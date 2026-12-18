<?php

use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function attempt(string $email, string $password, string $ip)
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password]);
}

it('throttles progressively per account without locking it permanently', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $i) {
        attempt($user->email, 'faux', "198.51.100.$i")->assertUnprocessable();
    }

    // Même avec le bon mot de passe, depuis une autre IP : le compte est temporairement limité.
    attempt($user->email, 'mot-de-passe-test-12', '198.51.100.99')
        ->assertStatus(429)
        ->assertHeader('Retry-After', '60');

    $this->travel(61)->seconds();
    attempt($user->email, 'faux', '198.51.100.50')->assertUnprocessable();
    attempt($user->email, 'faux', '198.51.100.50')->assertStatus(429)->assertHeader('Retry-After', '300');

    $this->travel(301)->seconds();
    attempt($user->email, 'mot-de-passe-test-12', '198.51.100.51')->assertOk();

    // Succès : compteur remis à zéro.
    attempt($user->email, 'faux', '198.51.100.52')->assertUnprocessable();
});

it('throttles per IP across different accounts', function () {
    foreach (range(1, 20) as $i) {
        attempt("inconnu$i@example.test", 'faux', '192.0.2.1')->assertUnprocessable();
    }

    attempt('autre@example.test', 'faux', '192.0.2.1')->assertStatus(429);
    attempt('autre@example.test', 'faux', '192.0.2.2')->assertUnprocessable();
});

it('logs throttled attempts as failures', function () {
    $user = User::factory()->create();
    foreach (range(1, 6) as $i) {
        attempt($user->email, 'faux', '198.51.100.7');
    }

    expect(LoginLog::where('user_id', $user->id)->count())->toBe(6);
});
