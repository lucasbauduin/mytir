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
}
