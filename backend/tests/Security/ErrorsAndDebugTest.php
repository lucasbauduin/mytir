<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
});

it('keeps debug disabled unless explicitly enabled by the environment', function () {
    expect(file_get_contents(base_path('config/app.php')))->toContain("'debug' => (bool) env('APP_DEBUG', false)");
});

it('returns a generic JSON error without trace, path or SQL on an internal failure', function () {
    config(['app.debug' => false]);
    Route::middleware('api')->get('/api/v1/__boom', function () {
        DB::select('SELECT * FROM table_qui_nexiste_pas');
    });

    $response = $this->getJson('/api/v1/__boom')->assertStatus(500);
    $body = $response->getContent();

    expect($response->json())->toHaveKey('message')
        ->and($body)->not->toContain('table_qui_nexiste_pas')->not->toContain('SQLSTATE')
        ->not->toContain('/var/www')->not->toContain('vendor/')->not->toContain('"trace"')->not->toContain('"exception"')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('answers JSON errors for unknown routes, wrong methods and malformed bodies', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->getJson('/api/v1/nope')->assertNotFound()->assertJsonStructure(['message']);
    $this->deleteJson('/api/v1/me')->assertStatus(405)->assertJsonStructure(['message']);
    $this->call('PATCH', '/api/v1/me', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_REFERER' => 'http://localhost'], '{"first_name":')
        ->assertStatus(422);
});

it('validates payload types instead of failing', function () {
    $this->actingAs(User::factory()->create());

    foreach ([['first_name' => ['a']], ['last_name' => ['x' => 'y']], ['phone' => str_repeat('9', 5000)], ['first_name' => str_repeat('é', 10000)]] as $payload) {
        $this->patchJson('/api/v1/me', $payload)->assertUnprocessable()->assertJsonStructure(['errors']);
    }
});

it('does not reveal an authorization error as a server error for invalid identifiers', function () {
    $this->actingAs(User::factory()->create());

    $this->postJson('/api/v1/notifications/not-a-uuid/read')->assertStatus(404);
});
