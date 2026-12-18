<?php

namespace App\Actions\Account;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Account\ManagerGuard;
use App\Services\CompetitorDeactivationHooks;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeactivateUser
{
    public function __construct(
        private readonly ManagerGuard $guard,
        private readonly CompetitorDeactivationHooks $hooks,
        private readonly RevokeAccountSessions $sessions,
    ) {}

    /** @throws ValidationException */
    public function __invoke(User $actor, User $target): User
    {
        return DB::transaction(function () use ($actor, $target) {
            $locked = $this->guard->lock($target);
            $user = $locked->get($target->id) ?? throw ValidationException::withMessages(['status' => 'Compte introuvable.']);

            if ($user->is($actor)) {
                throw ValidationException::withMessages(['status' => 'Vous ne pouvez pas désactiver votre propre compte.']);
            }

            if ($user->status !== UserStatus::Active) {
                throw ValidationException::withMessages(['status' => 'Seul un compte actif peut être désactivé.']);
            }

            $user->status = UserStatus::Disabled;
            $this->guard->assertManagerRemains($locked, 'status');
            $user->save();

            $this->sessions->forUser($user);

            if ($user->role === Role::Competitor) {
                $this->hooks->run($user, $actor);
            }

            AuditLog::create([
                'actor_id' => $actor->id,
                'action' => 'USER_DEACTIVATED',
                'entity_type' => 'user',
                'entity_id' => $user->uuid,
                'description' => 'Désactivation d\'un compte.',
                'old_values' => ['status' => UserStatus::Active->value],
                'new_values' => ['status' => UserStatus::Disabled->value],
            ]);

            return $user;
        });
    }
}
