<?php

namespace App\Actions\Account;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Account\ManagerGuard;
use App\Services\Audit\AuditTrail;
use App\Services\CompetitorDeactivationHooks;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeactivateUser
{
    public function __construct(
        private readonly ManagerGuard $guard,
        private readonly CompetitorDeactivationHooks $hooks,
        private readonly RevokeAccountSessions $sessions,
        private readonly AuditTrail $audit,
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

            $this->audit->record(
                $actor, 'USER_DEACTIVATED', 'user', $user->uuid, 'Désactivation d\'un compte.',
                ['status' => UserStatus::Active->value], ['status' => UserStatus::Disabled->value],
            );

            return $user;
        });
    }
}
