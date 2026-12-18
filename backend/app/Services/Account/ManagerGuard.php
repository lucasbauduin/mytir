<?php

namespace App\Services\Account;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Règle du dernier gestionnaire actif (REGLES_METIER §1.5).
 * Verrouille en une seule requête ordonnée par id le compte cible et tous les gestionnaires actifs :
 * l'ordre de verrouillage est stable, ce qui évite les interblocages entre opérations concurrentes.
 */
class ManagerGuard
{
    /**
     * À appeler dans une transaction.
     *
     * @return Collection<int, User> comptes verrouillés, indexés par id
     */
    public function lock(User $target): Collection
    {
        return User::query()
            ->where(fn ($query) => $query->whereKey($target->id)
                ->orWhere(fn ($q) => $q->where('role', Role::SportsManagement->value)->where('status', UserStatus::Active->value)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * Vérifie, sur l'état en mémoire déjà modifié des comptes verrouillés, qu'un gestionnaire actif subsiste.
     *
     * @param  Collection<int, User>  $locked
     *
     * @throws ValidationException
     */
    public function assertManagerRemains(Collection $locked, string $field): void
    {
        $remaining = $locked->filter(fn (User $user) => $user->isSportsManagement() && $user->isActive())->count();

        if ($remaining < 1) {
            throw ValidationException::withMessages([
                $field => 'Il doit rester au moins un gestionnaire actif : attribuez d\'abord le rôle à un autre compte actif.',
            ]);
        }
    }
}
