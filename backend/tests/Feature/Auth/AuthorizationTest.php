<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

it('lets a user view only themselves unless they manage the club', function () {
    $competitor = User::factory()->create();
    $other = User::factory()->create();
    $manager = User::factory()->manager()->create();

    expect(Gate::forUser($competitor)->allows('view', $competitor))->toBeTrue()
        ->and(Gate::forUser($competitor)->allows('view', $other))->toBeFalse()
        ->and(Gate::forUser($manager)->allows('view', $other))->toBeTrue();
});

it('restricts routes by role through the role middleware', function () {
    Route::middleware(['api', 'auth:sanctum', 'role:SPORTS_MANAGEMENT'])
        ->get('/api/v1/_test/manager-only', fn () => response()->json(['ok' => true]));

    $this->getJson('/api/v1/_test/manager-only')->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson('/api/v1/_test/manager-only')->assertForbidden();
    $this->actingAs(User::factory()->manager()->create())->getJson('/api/v1/_test/manager-only')->assertOk();
});
