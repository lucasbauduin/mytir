<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;

function runCommand(string $password = 'un-mot-de-passe-long'): PendingCommand
{
    return test()->artisan('mytir:create-first-manager', [
        '--email' => 'Gestion@Club.test', '--first-name' => 'Alice', '--last-name' => 'Martin',
    ])->expectsQuestion('Mot de passe (12 caractères minimum)', $password)
        ->expectsQuestion('Confirmer le mot de passe', $password);
}

it('creates the first active manager with a hashed password and an audit entry', function () {
    runCommand()->assertSuccessful();

    $user = User::firstOrFail();
    expect($user->role)->toBe(Role::SportsManagement)
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->email)->toBe('gestion@club.test')
        ->and(Hash::check('un-mot-de-passe-long', $user->password))->toBeTrue()
        ->and(AuditLog::where('action', 'FIRST_MANAGER_CREATED')->count())->toBe(1);
    expect(json_encode(AuditLog::all()->toArray()))->not->toContain('un-mot-de-passe-long');
});

it('refuses when a manager already exists, whatever its status', function () {
    User::factory()->manager()->disabled()->create();

    runCommand()->assertFailed();
    expect(User::count())->toBe(1);
});

it('refuses passwords shorter than 12 characters', function () {
    runCommand('court')->assertExitCode(2);
    expect(User::count())->toBe(0);
});
