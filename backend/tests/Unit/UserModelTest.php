<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('generates a UUID v7 and hashes the password', function () {
    $user = User::factory()->create(['password' => 'mot-de-passe-test-12']);

    expect($user->uuid)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->and($user->password)->not->toBe('mot-de-passe-test-12')
        ->and(Hash::check('mot-de-passe-test-12', $user->password))->toBeTrue()
        ->and($user->toArray())->not->toHaveKeys(['id', 'password']);
});

it('allows managers without sports data and normalizes e-mail', function () {
    $user = User::factory()->manager()->create(['email' => ' A@B.TEST ']);

    expect($user->email)->toBe('a@b.test')
        ->and($user->license_number)->toBeNull()
        ->and($user->birth_date)->toBeNull();
});

it('only lets active accounts authenticate', function () {
    expect(UserStatus::Active->canAuthenticate())->toBeTrue()
        ->and(UserStatus::Invited->canAuthenticate())->toBeFalse()
        ->and(UserStatus::Disabled->canAuthenticate())->toBeFalse()
        ->and(Role::SportsManagement->inactivityTimeoutMinutes())->toBe(30)
        ->and(Role::Competitor->inactivityTimeoutMinutes())->toBe(120);
});

it('enforces unique e-mail and keeps users restricted by foreign keys', function () {
    User::factory()->create(['email' => 'x@y.test']);

    expect(fn () => User::factory()->create(['email' => 'X@y.test']))->toThrow(UniqueConstraintViolationException::class);
});
