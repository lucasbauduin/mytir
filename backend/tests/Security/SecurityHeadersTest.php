<?php

use App\Models\User;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function expectSecurityHeaders($response): void
{
    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('Content-Security-Policy'))->toBe("default-src 'none'; frame-ancestors 'none'")
        ->and($response->headers->has('Strict-Transport-Security'))->toBeFalse();
}

it('sends security headers on success, errors and unknown routes', function () {
    $user = User::factory()->create();

    expectSecurityHeaders($this->actingAs($user)->getJson('/api/v1/me')->assertOk());
    expectSecurityHeaders($this->actingAs($user)->getJson('/api/v1/users')->assertForbidden());
    expectSecurityHeaders($this->actingAs($user)->getJson('/api/v1/inexistant')->assertNotFound());
    expectSecurityHeaders($this->actingAs($user)->deleteJson('/api/v1/me')->assertStatus(405));
    expectSecurityHeaders($this->postJson('/api/v1/auth/login', [])->assertUnprocessable());
});

it('forbids caching of authenticated and denied responses', function () {
    $user = User::factory()->create();

    foreach ([$this->actingAs($user)->getJson('/api/v1/me'), $this->actingAs($user)->getJson('/api/v1/users')] as $response) {
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
    }
    auth()->forgetGuards();
    $this->app['auth']->forgetGuards();
    expect($this->getJson('/api/v1/me')->assertUnauthorized()->headers->get('Cache-Control'))->toContain('no-store');
});

it('sends security headers and no-store on exports', function () {
    $manager = User::factory()->manager()->create();
    $response = $this->actingAs($manager)->get('/api/v1/registrations/export?format=csv')->assertOk();

    expectSecurityHeaders($response);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});
