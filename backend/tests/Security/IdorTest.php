<?php

use App\Enums\RegistrationStatus;
use App\Models\Registration;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->w = securityWorld();
});

it('hides the registration of another competitor behind a 404 on cancel and change', function () {
    $this->actingAs($this->w->alice);

    $this->postJson("/api/v1/registrations/{$this->w->bobReg->uuid}/cancel", [])->assertNotFound();
    $this->postJson("/api/v1/registrations/{$this->w->bobReg->uuid}/change", ['series_id' => $this->w->seriesA->uuid])->assertNotFound();

    expect($this->w->bobReg->refresh()->status)->toBe(RegistrationStatus::Confirmed)
        ->and(Registration::where('user_id', $this->w->bob->id)->count())->toBe(1);
});

it('refuses to let a competitor register someone else', function () {
    $this->actingAs($this->w->alice)
        ->postJson("/api/v1/series/{$this->w->seriesA->uuid}/registrations", ['user_id' => $this->w->bob->uuid])
        ->assertForbidden();

    expect(Registration::where('user_id', $this->w->bob->id)->where('series_id', $this->w->seriesA->id)->exists())->toBeFalse();
});

it('keeps the competitor lists limited to the authenticated account', function (string $path) {
    $response = $this->actingAs($this->w->alice)->getJson($path)->assertOk();

    expect($response->getContent())
        ->not->toContain($this->w->bobReg->uuid)
        ->not->toContain($this->w->bob->uuid)
        ->not->toContain('bob@example.test')
        ->not->toContain('Biathlon')
        ->not->toContain('Privé Bob');
})->with(['/api/v1/me/registrations', '/api/v1/me/registrations/history', '/api/v1/me/history',
    '/api/v1/me/dashboard', '/api/v1/notifications', '/api/v1/me/sessions', '/api/v1/me/login-history']);

it('refuses to a competitor every resource reserved to management, by UUID of another account', function (string $path) {
    $path = str_replace(['{bob}', '{bobReg}', '{seriesB}'], [$this->w->bob->uuid, $this->w->bobReg->uuid, $this->w->seriesB->uuid], $path);

    $this->actingAs($this->w->alice)->getJson($path)->assertForbidden();
})->with([
    '/api/v1/users/{bob}', '/api/v1/users/{bob}/category', '/api/v1/users/{bob}/registrations/history',
    '/api/v1/series/{seriesB}/participants', '/api/v1/series/{seriesB}/registrations/history',
    '/api/v1/registrations', '/api/v1/audit-logs', '/api/v1/email-logs',
]);

it('does not let a competitor modify another account or its registration state', function () {
    $this->actingAs($this->w->alice);

    $this->patchJson("/api/v1/users/{$this->w->bob->uuid}", ['first_name' => 'Pirate'])->assertForbidden();
    $this->postJson("/api/v1/users/{$this->w->bob->uuid}/deactivate", [])->assertForbidden();
    $this->patchJson("/api/v1/registrations/{$this->w->bobReg->uuid}/attendance", ['attendance_status' => 'PRESENT'])->assertForbidden();
    $this->putJson("/api/v1/registrations/{$this->w->bobReg->uuid}/result", ['score' => 99])->assertForbidden();

    expect($this->w->bob->refresh()->first_name)->toBe('Bob');
});

it('answers 404 for a notification or a session handle that belongs to another account', function () {
    $this->actingAs($this->w->alice);

    $this->postJson("/api/v1/notifications/{$this->w->bobNotification->id}/read")->assertNotFound();
    $this->deleteJson('/api/v1/me/sessions/'.str_repeat('a', 64))->assertNotFound();

    expect($this->w->bobNotification->refresh()->read_at)->toBeNull();
});

it('does not expose the personal history export of another account', function () {
    $response = $this->actingAs($this->w->alice)->get('/api/v1/me/history/export')->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    // Pas d'identifiant en paramètre : l'export ne peut viser que le compte authentifié.
    $this->get("/api/v1/me/history/export?user_id={$this->w->bob->uuid}")->assertOk();
});
