<?php

use App\Models\AuditLog;
use App\Models\ClubSetting;
use App\Models\User;
use App\Services\Club\ClubSettings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create();
});

it('restricts club settings to sports management', function () {
    $competitor = User::factory()->create();

    $this->getJson('/api/v1/club-settings')->assertUnauthorized();
    $this->patchJson('/api/v1/club-settings', ['club_name' => 'X'])->assertUnauthorized();
    $this->actingAs($competitor)->getJson('/api/v1/club-settings')->assertForbidden();
    $this->actingAs($competitor)->patchJson('/api/v1/club-settings', ['club_name' => 'X'])->assertForbidden();
    $this->actingAs($this->manager)->postJson('/api/v1/club-settings', [])->assertStatus(405);
    $this->actingAs($this->manager)->deleteJson('/api/v1/club-settings')->assertStatus(405);

    expect(ClubSetting::first()->club_name)->toBe('Club de tir')->and(AuditLog::count())->toBe(0);
});

it('returns the seeded single row', function () {
    $this->actingAs($this->manager)->getJson('/api/v1/club-settings')
        ->assertOk()
        ->assertJsonPath('data.club_name', 'Club de tir')
        ->assertJsonPath('data.contact_email', null);
    expect(ClubSetting::count())->toBe(1);
});

it('updates partially and audits old and new values', function () {
    $this->actingAs($this->manager)->patchJson('/api/v1/club-settings', [
        'club_name' => '  Tir de Lyon ', 'contact_email' => 'contact@club.test', 'phone' => '', 'city' => 'Lyon',
    ])->assertOk()->assertJsonPath('data.club_name', 'Tir de Lyon')->assertJsonPath('data.phone', null);

    $this->actingAs($this->manager)->patchJson('/api/v1/club-settings', ['city' => 'Villeurbanne'])
        ->assertOk()->assertJsonPath('data.club_name', 'Tir de Lyon')->assertJsonPath('data.contact_email', 'contact@club.test');
    // aucun changement : pas d'audit
    $this->actingAs($this->manager)->patchJson('/api/v1/club-settings', ['city' => 'Villeurbanne'])->assertOk();

    $logs = AuditLog::where('action', 'CLUB_SETTINGS_UPDATED')->orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs[0]->actor_id)->toBe($this->manager->id)
        ->and($logs[0]->entity_id)->toBe('1')
        ->and($logs[0]->old_values)->toBe(['club_name' => 'Club de tir', 'city' => null, 'contact_email' => null])
        ->and($logs[0]->new_values)->toBe(['club_name' => 'Tir de Lyon', 'city' => 'Lyon', 'contact_email' => 'contact@club.test'])
        ->and($logs[1]->old_values)->toBe(['city' => 'Lyon'])
        ->and($logs[1]->new_values)->toBe(['city' => 'Villeurbanne']);
    expect(ClubSetting::count())->toBe(1);
});

it('validates input', function () {
    $this->actingAs($this->manager)->patchJson('/api/v1/club-settings', [
        'club_name' => '   ', 'contact_email' => 'pas-un-email', 'postal_code' => str_repeat('1', 21), 'phone' => str_repeat('0', 31),
    ])->assertUnprocessable()->assertJsonValidationErrors(['club_name', 'contact_email', 'postal_code', 'phone']);
    $this->actingAs($this->manager)->patchJson('/api/v1/club-settings', ['club_name' => null])->assertUnprocessable();

    expect(ClubSetting::first()->club_name)->toBe('Club de tir')->and(AuditLog::count())->toBe(0);
});

it('enforces a single row on MariaDB', function () {
    $insert = fn (int $id) => DB::table('club_settings')->insert(['id' => $id, 'club_name' => 'Autre']);

    expect(fn () => $insert(1))->toThrow(QueryException::class);
    expect(fn () => $insert(2))->toThrow(QueryException::class);
    expect(fn () => DB::table('club_settings')->where('id', 1)->update(['id' => 2]))->toThrow(QueryException::class);
    expect(DB::table('club_settings')->count())->toBe(1);
});

it('recreates the row if missing and exposes it through the reusable service', function () {
    DB::table('club_settings')->delete();

    $service = app(ClubSettings::class);
    expect($service->current()->club_name)->toBe('Club de tir')->and(ClubSetting::count())->toBe(1);

    $this->actingAs($this->manager)->patchJson('/api/v1/club-settings', ['club_name' => 'Nouveau'])->assertOk();
    expect(app(ClubSettings::class)->current()->club_name)->toBe('Nouveau');
});
