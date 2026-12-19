<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
});

it('rejects a stateful state-changing request without CSRF token', function () {
    $this->app['env'] = 'production';
    $user = User::factory()->create();

    $this->withHeaders(['Referer' => 'http://localhost'])->actingAs($user)
        ->patchJson('/api/v1/me', ['first_name' => 'Pirate'])->assertStatus(419);

    expect($user->refresh()->first_name)->not->toBe('Pirate');
});

it('rejects a stateful login without CSRF token', function () {
    $this->app['env'] = 'production';

    $this->withHeaders(['Referer' => 'http://localhost'])
        ->postJson('/api/v1/auth/login', ['email' => 'a@example.test', 'password' => 'x'])->assertStatus(419);
});

it('issues the CSRF cookie and keeps a HttpOnly SameSite session policy', function () {
    expect(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax')
        ->and(config('session.driver'))->not->toBe('cookie');

    $response = $this->withHeaders(['Referer' => 'http://localhost'])->get('/sanctum/csrf-cookie')->assertNoContent();

    expect(collect($response->headers->getCookies())->map->getName())->toContain('XSRF-TOKEN');
});

it('regenerates the session identifier at login to prevent fixation', function () {
    $user = User::factory()->create();
    $this->withHeaders(['Referer' => 'http://localhost']);

    $this->getJson('/api/v1/me')->assertUnauthorized();
    $before = session()->getId();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'mot-de-passe-test-12'])->assertOk();

    expect(session()->getId())->not->toBe($before);
});

it('stops serving an account disabled after login', function () {
    $user = User::factory()->create();
    $this->withHeaders(['Referer' => 'http://localhost'])->actingAs($user)->getJson('/api/v1/me')->assertOk();

    $user->update(['status' => 'DISABLED']);

    $this->withHeaders(['Referer' => 'http://localhost'])->actingAs($user->fresh())->getJson('/api/v1/me')->assertUnauthorized();
});

it('does not authenticate a forged bearer token', function () {
    $this->withToken('1|jeton-forge')->getJson('/api/v1/me')->assertUnauthorized();
});
