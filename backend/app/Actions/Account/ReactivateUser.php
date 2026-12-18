<?php

namespace App\Actions\Account;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReactivateUser
{
    /** @throws ValidationException */
    public function __invoke(User $actor, User $target): User
    {
        return DB::transaction(function () use ($actor, $target) {
            $user = User::whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($user->status !== UserStatus::Disabled) {
                throw ValidationException::withMessages(['status' => 'Seul un compte désactivé peut être réactivé.']);
            }

            $user->update(['status' => UserStatus::Active]);

            AuditLog::create([
                'actor_id' => $actor->id,
                'action' => 'USER_REACTIVATED',
                'entity_type' => 'user',
                'entity_id' => $user->uuid,
                'description' => 'Réactivation d\'un compte.',
                'old_values' => ['status' => UserStatus::Disabled->value],
                'new_values' => ['status' => UserStatus::Active->value],
            ]);

            return $user;
        });
    }
}
