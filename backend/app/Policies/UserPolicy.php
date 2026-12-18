<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /** Un utilisateur consulte son propre compte ; la gestion sportive consulte tous les comptes. */
    public function view(User $actor, User $target): bool
    {
        return $actor->is($target) || $actor->isSportsManagement();
    }

    /** Seule la gestion sportive invite (compétiteur ou autre gestionnaire). */
    public function invite(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    /** Chacun modifie uniquement son propre profil. */
    public function update(User $actor, User $target): bool
    {
        return $actor->is($target);
    }
}
