<?php

namespace App\Actions\Account;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Account\ManagerGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateUserAccount
{
    public function __construct(
        private readonly ManagerGuard $guard,
        private readonly RevokeAccountSessions $sessions,
    ) {}

    /**
     * Données modifiables par la gestion sportive : identité, téléphone, licence, date de naissance, sexe, rôle.
     * L'e-mail n'est pas modifiable ici.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function __invoke(User $actor, User $target, array $data): User
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            $locked = $this->guard->lock($target);
            $user = $locked->get($target->id) ?? throw ValidationException::withMessages(['role' => 'Compte introuvable.']);

            $user->fill($data);
            $changes = $user->getDirty();

            if ($changes === []) {
                return $user;
            }

            $roleChanged = array_key_exists('role', $changes);

            if ($roleChanged) {
                if ($user->is($actor)) {
                    throw ValidationException::withMessages(['role' => 'Vous ne pouvez pas modifier votre propre rôle.']);
                }
                $this->guard->assertManagerRemains($locked, 'role');
            }

            $old = array_intersect_key($user->getOriginal(), $changes);
            $user->save();
            $changes = $this->scalar(array_intersect_key($user->getAttributes(), $changes));
            $old = $this->scalar($old);

            $other = array_diff_key($changes, ['role' => true, 'updated_at' => true]);
            if ($other !== []) {
                $this->audit($actor, $user, 'USER_UPDATED', 'Modification d\'un compte par la gestion sportive.', array_intersect_key($old, $other), $other);
            }

            if ($roleChanged) {
                $this->audit($actor, $user, 'USER_ROLE_CHANGED', 'Changement de rôle d\'un compte.', ['role' => $old['role']], ['role' => $changes['role']]);
                $this->sessions->forUser($user);
            }

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function scalar(array $values): array
    {
        unset($values['updated_at']);

        return array_map(fn ($value) => match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            default => $value,
        }, array_merge($values, isset($values['birth_date']) ? ['birth_date' => substr((string) $values['birth_date'], 0, 10)] : []));
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function audit(User $actor, User $user, string $action, string $description, array $old, array $new): void
    {
        AuditLog::create([
            'actor_id' => $actor->id,
            'action' => $action,
            'entity_type' => 'user',
            'entity_id' => $user->uuid,
            'description' => $description,
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }
}
