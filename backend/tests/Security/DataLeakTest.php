<?php

use App\Models\News;
use Illuminate\Testing\TestResponse;

const FORBIDDEN_KEYS = [
    'password', 'password_confirmation', 'remember_token', 'token', 'token_hash', 'access_token', 'secret',
    'api_key', 'payload', 'ip_hash', 'pivot', 'deleted_at', 'email_verified_at', 'two_factor_secret',
];

/** Clés interdites (comparaison insensible à la casse) trouvées, avec leur chemin, dans une structure JSON. */
function leakedKeys(mixed $data, string $path = ''): array
{
    $found = [];
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            $here = $path.'.'.$key;
            if (is_string($key) && in_array(strtolower($key), FORBIDDEN_KEYS, true)) {
                $found[] = $here;
            }
            $found = array_merge($found, leakedKeys($value, $here));
        }
    }

    return $found;
}

function assertNoLeak(TestResponse $response, array $forbiddenValues = []): void
{
    $body = $response->getContent();

    expect(leakedKeys($response->json()))->toBe([], 'clé sensible exposée')
        ->and($body)->not->toMatch('/\$2[aby]\$\d{2}\$/', 'hash de mot de passe exposé')
        ->and($body)->not->toContain('mot-de-passe-test-12');
    foreach ($forbiddenValues as $value) {
        expect($body)->not->toContain($value);
    }
}

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->w = securityWorld();
    $this->news = News::factory()->create();
});

it('never leaks secrets, hashes or internal keys in competitor responses', function () {
    $w = $this->w;
    $this->actingAs($w->alice);
    $paths = [
        '/api/v1/me', '/api/v1/me/dashboard', '/api/v1/me/history', '/api/v1/me/login-history', '/api/v1/me/sessions',
        '/api/v1/me/registrations', '/api/v1/me/registrations/history', '/api/v1/notifications', '/api/v1/notifications/unread-count',
        '/api/v1/news', '/api/v1/competitions', "/api/v1/competitions/{$w->competition->uuid}",
        "/api/v1/competitions/{$w->competition->uuid}/series", "/api/v1/series/{$w->seriesA->uuid}",
    ];

    foreach ($paths as $path) {
        assertNoLeak($this->getJson($path)->assertOk(), [$w->manager->uuid, $w->manager->email, 'Gestion', 'Gaëlle']);
    }
});

it('does not reveal the manager identity nor management fields to a competitor on registration writes', function () {
    $w = $this->w;
    $this->actingAs($w->alice);

    $response = $this->postJson("/api/v1/registrations/{$w->aliceReg->uuid}/cancel", [])->assertOk();

    assertNoLeak($response, [$w->manager->uuid, 'Gestion']);
    expect($response->json('data'))->not->toHaveKeys(['created_by', 'cancelled_by', 'cancellation_comment', 'competitor']);
});

it('never leaks secrets or hashes in management responses', function () {
    $w = $this->w;
    $this->actingAs($w->manager);
    $paths = [
        '/api/v1/users', "/api/v1/users/{$w->alice->uuid}", '/api/v1/registrations', '/api/v1/audit-logs', '/api/v1/email-logs',
        "/api/v1/series/{$w->seriesA->uuid}/participants",
        "/api/v1/users/{$w->alice->uuid}/registrations/history", '/api/v1/stats', '/api/v1/club-settings', '/api/v1/me',
        '/api/v1/me/sessions', '/api/v1/notifications', '/api/v1/news', '/api/v1/seasons', '/api/v1/shooting-ranges',
    ];

    foreach ($paths as $path) {
        assertNoLeak($this->getJson($path)->assertOk());
    }
});

it('does not expose numeric internal keys on the user resource', function () {
    $this->actingAs($this->w->manager);

    $user = $this->getJson("/api/v1/users/{$this->w->alice->uuid}")->assertOk()->json('data');

    expect($user['id'])->toBe($this->w->alice->uuid)->and($user)->not->toHaveKeys(['password', 'remember_token', 'user_id']);
});

it('does not leak the password nor the account existence through login and reset responses', function () {
    $known = $this->postJson('/api/v1/auth/login', ['email' => 'alice@example.test', 'password' => 'mauvais-mot-de-passe-1']);
    $unknown = $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.test', 'password' => 'mauvais-mot-de-passe-1']);
    expect($known->getStatusCode())->toBe($unknown->getStatusCode())->and($known->json())->toBe($unknown->json());

    $a = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'alice@example.test']);
    $b = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test']);
    expect($a->getStatusCode())->toBe($b->getStatusCode())->and($a->json())->toBe($b->json());
});

it('returns a successful login payload without secrets', function () {
    $response = $this->postJson('/api/v1/auth/login', ['email' => 'alice@example.test', 'password' => 'mot-de-passe-test-12'])->assertOk();

    assertNoLeak($response);
});
