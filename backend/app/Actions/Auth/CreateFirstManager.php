<?php

namespace App\Actions\Auth;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Exceptions\FirstManagerAlreadyExistsException;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateFirstManager
{
    /** @throws FirstManagerAlreadyExistsException si un compte SPORTS_MANAGEMENT existe, quel que soit son statut */
    public function __invoke(string $firstName, string $lastName, string $email, string $password): User
    {
        return DB::transaction(function () use ($firstName, $lastName, $email, $password) {
            if (User::where('role', Role::SportsManagement)->lockForUpdate()->exists()) {
                throw new FirstManagerAlreadyExistsException;
            }

            $user = User::create([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'password' => $password,
                'role' => Role::SportsManagement,
                'status' => UserStatus::Active,
            ]);

            AuditLog::create([
                'actor_id' => null,
                'action' => 'FIRST_MANAGER_CREATED',
                'entity_type' => 'user',
                'entity_id' => $user->uuid,
                'description' => 'Création du premier compte de la gestion sportive par commande Artisan.',
                'new_values' => ['role' => $user->role->value, 'status' => $user->status->value],
            ]);

            return $user;
        });
    }
}
