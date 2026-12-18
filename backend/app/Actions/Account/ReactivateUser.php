<?php

namespace App\Actions\Account;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReactivateUser
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @throws ValidationException */
    public function __invoke(User $actor, User $target): User
    {
        return DB::transaction(function () use ($actor, $target) {
            $user = User::whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($user->status !== UserStatus::Disabled) {
                throw ValidationException::withMessages(['status' => 'Seul un compte désactivé peut être réactivé.']);
            }

            $user->update(['status' => UserStatus::Active]);

            $this->audit->record(
                $actor, 'USER_REACTIVATED', 'user', $user->uuid, 'Réactivation d\'un compte.',
                ['status' => UserStatus::Disabled->value], ['status' => UserStatus::Active->value],
            );

            return $user;
        });
    }
}
