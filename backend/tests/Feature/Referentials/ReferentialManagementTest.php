<?php

use App\Exceptions\DomainRuleException;
use App\Models\AuditLog;
use App\Models\Discipline;
use App\Models\ShootingRange;
use App\Models\User;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create();
});

it('restricts every referential route to sports management', function () {
    $competitor = User::factory()->create();
    $d = Discipline::factory()->create();
    $r = ShootingRange::factory()->create();
    $routes = [
        ['getJson', '/api/v1/disciplines'], ['postJson', '/api/v1/disciplines'],
        ['getJson', "/api/v1/disciplines/{$d->uuid}"], ['patchJson', "/api/v1/disciplines/{$d->uuid}"],
        ['postJson', "/api/v1/disciplines/{$d->uuid}/activate"], ['postJson', "/api/v1/disciplines/{$d->uuid}/deactivate"],
        ['getJson', '/api/v1/shooting-ranges'], ['postJson', '/api/v1/shooting-ranges'],
        ['getJson', "/api/v1/shooting-ranges/{$r->uuid}"], ['patchJson', "/api/v1/shooting-ranges/{$r->uuid}"],
        ['postJson', "/api/v1/shooting-ranges/{$r->uuid}/activate"], ['postJson', "/api/v1/shooting-ranges/{$r->uuid}/deactivate"],
    ];

    foreach ($routes as [$method, $url]) {
        $this->{$method}($url)->assertUnauthorized();
    }
    foreach ($routes as [$method, $url]) {
        $this->actingAs($competitor)->{$method}($url)->assertForbidden();
    }
    expect(Discipline::count())->toBe(1)->and(ShootingRange::count())->toBe(1);
});

it('exposes no delete route', function () {
    $d = Discipline::factory()->create();
    $r = ShootingRange::factory()->create();
    $this->actingAs($this->manager)->deleteJson("/api/v1/disciplines/{$d->uuid}")->assertStatus(405);
    $this->actingAs($this->manager)->deleteJson("/api/v1/shooting-ranges/{$r->uuid}")->assertStatus(405);
});

it('creates, updates and audits a discipline', function () {
    $id = $this->actingAs($this->manager)->postJson('/api/v1/disciplines', ['name' => '  Carabine 50 m ', 'description' => ''])
        ->assertCreated()->assertJsonPath('data.name', 'Carabine 50 m')->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.description', null)->json('data.id');

    $this->actingAs($this->manager)->patchJson("/api/v1/disciplines/$id", ['description' => 'Couché'])
        ->assertOk()->assertJsonPath('data.description', 'Couché');
    // aucun changement : pas d'audit supplémentaire
    $this->actingAs($this->manager)->patchJson("/api/v1/disciplines/$id", ['description' => 'Couché'])->assertOk();

    expect(AuditLog::where('action', 'DISCIPLINE_CREATED')->where('actor_id', $this->manager->id)->count())->toBe(1);
    $update = AuditLog::where('action', 'DISCIPLINE_UPDATED')->get();
    expect($update)->toHaveCount(1)
        ->and($update[0]->old_values)->toBe(['description' => null])
        ->and($update[0]->new_values)->toBe(['description' => 'Couché']);
});

it('validates disciplines and enforces unique names case-insensitively', function () {
    Discipline::factory()->create(['name' => 'Pistolet 10 m']);
    $other = Discipline::factory()->create();

    $this->actingAs($this->manager)->postJson('/api/v1/disciplines', [])->assertJsonValidationErrors('name');
    $this->actingAs($this->manager)->postJson('/api/v1/disciplines', ['name' => 'pistolet 10 M'])->assertJsonValidationErrors('name');
    $this->actingAs($this->manager)->postJson('/api/v1/disciplines', ['name' => str_repeat('a', 121)])->assertJsonValidationErrors('name');
    $this->actingAs($this->manager)->patchJson("/api/v1/disciplines/{$other->uuid}", ['name' => 'Pistolet 10 m'])->assertJsonValidationErrors('name');
    $this->actingAs($this->manager)->patchJson("/api/v1/disciplines/{$other->uuid}", ['name' => $other->name])->assertOk();
    // is_active n'est pas modifiable par PATCH
    $this->actingAs($this->manager)->patchJson("/api/v1/disciplines/{$other->uuid}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', true);
});

it('activates and deactivates idempotently with audit and keeps the record', function () {
    $d = Discipline::factory()->create();
    $r = ShootingRange::factory()->create();

    foreach ([["disciplines/{$d->uuid}", 'DISCIPLINE'], ["shooting-ranges/{$r->uuid}", 'SHOOTING_RANGE']] as [$path, $prefix]) {
        $this->actingAs($this->manager)->postJson("/api/v1/$path/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->actingAs($this->manager)->postJson("/api/v1/$path/deactivate")->assertOk();
        $this->actingAs($this->manager)->getJson("/api/v1/$path")->assertOk()->assertJsonPath('data.is_active', false);
        expect(AuditLog::where('action', "{$prefix}_DEACTIVATED")->count())->toBe(1);
        $this->actingAs($this->manager)->postJson("/api/v1/$path/activate")->assertOk()->assertJsonPath('data.is_active', true);
        $this->actingAs($this->manager)->postJson("/api/v1/$path/activate")->assertOk();
        expect(AuditLog::where('action', "{$prefix}_ACTIVATED")->count())->toBe(1);
    }
});

it('lists disciplines and ranges with an active filter', function () {
    Discipline::factory()->create(['name' => 'B']);
    Discipline::factory()->create(['name' => 'A']);
    Discipline::factory()->inactive()->create(['name' => 'C']);
    ShootingRange::factory()->create();
    ShootingRange::factory()->inactive()->create();

    $this->actingAs($this->manager)->getJson('/api/v1/disciplines')->assertJsonPath('data.0.name', 'A')->assertJsonCount(3, 'data');
    $this->actingAs($this->manager)->getJson('/api/v1/disciplines?is_active=0')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'C');
    $this->actingAs($this->manager)->getJson('/api/v1/shooting-ranges?is_active=1')->assertJsonCount(1, 'data');
    $this->actingAs($this->manager)->getJson('/api/v1/shooting-ranges?is_active=x')->assertUnprocessable();
});

it('creates and updates a shooting range with audit and identity uniqueness', function () {
    $payload = ['name' => 'Stand couvert', 'address' => '1 rue du Tir', 'postal_code' => '69000', 'city' => 'Lyon', 'additional_info' => ' '];
    $id = $this->actingAs($this->manager)->postJson('/api/v1/shooting-ranges', $payload)
        ->assertCreated()->assertJsonPath('data.additional_info', null)->assertJsonPath('data.is_active', true)->json('data.id');

    $this->actingAs($this->manager)->postJson('/api/v1/shooting-ranges', [...$payload, 'name' => 'stand COUVERT'])->assertJsonValidationErrors('name');
    $this->actingAs($this->manager)->postJson('/api/v1/shooting-ranges', [...$payload, 'city' => 'Villeurbanne'])->assertCreated();
    $this->actingAs($this->manager)->postJson('/api/v1/shooting-ranges', ['name' => 'X'])->assertJsonValidationErrors(['address', 'postal_code', 'city']);

    $this->actingAs($this->manager)->patchJson("/api/v1/shooting-ranges/$id", ['address' => '2 rue du Tir'])->assertOk();
    $this->actingAs($this->manager)->patchJson("/api/v1/shooting-ranges/$id", ['city' => 'Villeurbanne'])->assertJsonValidationErrors('name');

    expect(AuditLog::where('action', 'SHOOTING_RANGE_CREATED')->count())->toBe(2);
    $update = AuditLog::where('action', 'SHOOTING_RANGE_UPDATED')->sole();
    expect($update->old_values)->toBe(['address' => '1 rue du Tir'])->and($update->new_values)->toBe(['address' => '2 rue du Tir']);
});

it('refuses inactive referentials through assertActive', function () {
    Discipline::factory()->create()->assertActive();
    ShootingRange::factory()->create()->assertActive();

    expect(fn () => Discipline::factory()->inactive()->create()->assertActive())
        ->toThrow(fn (DomainRuleException $e) => expect($e->errorCode)->toBe('DISCIPLINE_INACTIVE'));
    expect(fn () => ShootingRange::factory()->inactive()->create()->assertActive())
        ->toThrow(fn (DomainRuleException $e) => expect($e->errorCode)->toBe('SHOOTING_RANGE_INACTIVE'));
    expect(Discipline::factory()->inactive()->create()->is_active)->toBeFalse();
});
