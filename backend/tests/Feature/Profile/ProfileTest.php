<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

it('requires authentication on every profile endpoint', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->patchJson('/api/v1/me', [])->assertUnauthorized();
    $this->postJson('/api/v1/me/password', [])->assertUnauthorized();
    $this->postJson('/api/v1/me/email-change', [])->assertUnauthorized();
    $this->getJson('/api/v1/me/sessions')->assertUnauthorized();
    $this->deleteJson('/api/v1/me/sessions/abc')->assertUnauthorized();
    $this->deleteJson('/api/v1/me/sessions')->assertUnauthorized();
    $this->getJson('/api/v1/me/login-history')->assertUnauthorized();
    $this->postJson('/api/v1/auth/reauthenticate', [])->assertUnauthorized();
});

it('updates name and phone, audits the change, and ignores protected fields', function () {
    $user = User::factory()->create(['phone' => null]);
    $before = $user->only(['email', 'role', 'status', 'license_number', 'sex']);
    $birth = $user->birth_date->toDateString();

    $this->actingAs($user)->patchJson('/api/v1/me', [
        'last_name' => ' Durand ', 'first_name' => 'Léa', 'phone' => '0601020304',
        'role' => 'SPORTS_MANAGEMENT', 'email' => 'x@example.test', 'license_number' => '1', 'birth_date' => '1990-01-01', 'sex' => 'F',
    ])->assertOk()->assertJsonPath('data.last_name', 'Durand')->assertJsonPath('data.phone', '0601020304');

    $user->refresh();
    expect($user->only(['email', 'role', 'status', 'license_number', 'sex']))->toEqual($before)
        ->and($user->birth_date->toDateString())->toBe($birth);

    $log = AuditLog::where('action', 'PROFILE_UPDATED')->sole();
    expect($log->actor_id)->toBe($user->id)->and($log->new_values)->toHaveKeys(['last_name', 'first_name', 'phone']);
});

it('validates the profile on the server and clears an empty phone', function () {
    $user = User::factory()->create(['phone' => '0600000000']);

    $this->actingAs($user)->patchJson('/api/v1/me', ['last_name' => '', 'first_name' => str_repeat('a', 121)])
        ->assertUnprocessable()->assertJsonValidationErrors(['last_name', 'first_name']);

    $this->actingAs($user)->patchJson('/api/v1/me', ['last_name' => 'A', 'first_name' => 'B', 'phone' => ''])->assertOk();
    expect($user->refresh()->phone)->toBeNull();
});

it('does not audit an unchanged profile', function () {
    $user = User::factory()->create(['phone' => null]);
    $this->actingAs($user)->patchJson('/api/v1/me', ['last_name' => $user->last_name, 'first_name' => $user->first_name])->assertOk();
    expect(AuditLog::where('action', 'PROFILE_UPDATED')->count())->toBe(0);
});
