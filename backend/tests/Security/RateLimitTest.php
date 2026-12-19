<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

it('throttles login attempts per IP across different accounts', function () {
    $threshold = config('auth_throttle.ip.threshold');

    foreach (range(1, $threshold) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->postJson('/api/v1/auth/login', ['email' => "inconnu{$i}@example.test", 'password' => 'faux'])->assertUnprocessable();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->postJson('/api/v1/auth/login', ['email' => 'autre@example.test', 'password' => 'faux'])
        ->assertStatus(429)->assertHeader('Retry-After');
});

it('applies the global API limit per user with a Retry-After header', function () {
    config(['account.throttle.api_per_minute' => 5]);
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    foreach (range(1, 5) as $i) {
        $this->actingAs($alice)->getJson('/api/v1/me')->assertOk();
    }

    $this->actingAs($alice)->getJson('/api/v1/me')->assertStatus(429)->assertHeader('Retry-After')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($bob)->getJson('/api/v1/me')->assertOk();
});

it('does not apply the global API limit to the exports which have their own limit', function () {
    config(['account.throttle.api_per_minute' => 2]);
    $manager = User::factory()->manager()->create();

    foreach (range(1, 4) as $i) {
        $this->actingAs($manager)->get('/api/v1/registrations/export?format=csv')->assertOk();
    }
});

it('limits the exports to ten per minute and per user', function () {
    $manager = User::factory()->manager()->create();

    foreach (range(1, 10) as $i) {
        $this->actingAs($manager)->get('/api/v1/registrations/export?format=csv')->assertOk();
    }

    $this->actingAs($manager)->get('/api/v1/registrations/export?format=csv')->assertStatus(429);
});

it('limits the public password reset and activation endpoints', function (string $path, array $payload) {
    $last = null;
    foreach (range(1, 40) as $i) {
        $last = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->postJson($path, $payload + ['n' => $i]);
        if ($last->getStatusCode() === 429) {
            break;
        }
    }

    expect($last->getStatusCode())->toBe(429);
})->with([
    ['/api/v1/auth/forgot-password', ['email' => 'inconnu@example.test']],
    ['/api/v1/auth/reset-password', ['email' => 'inconnu@example.test', 'token' => 'x', 'password' => 'x', 'password_confirmation' => 'x']],
    ['/api/v1/auth/activate', ['token' => 'inconnu', 'password' => 'x', 'password_confirmation' => 'x']],
]);
