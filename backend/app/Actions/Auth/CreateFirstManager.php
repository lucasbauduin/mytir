<?php

namespace App\Actions\Auth;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Exceptions\FirstManagerAlreadyExistsException;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class CreateFirstManager
{
    public function __construct(private readonly AuditTrail $audit) {}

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

            $this->audit->recordSystem(
                'FIRST_MANAGER_CREATED', 'user', $user->uuid,
                'Création du premier compte de la gestion sportive par commande Artisan.',
                null, ['role' => $user->role->value, 'status' => $user->status->value],
            );

            return $user;
        });
    }
}
