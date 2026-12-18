<?php

namespace App\Policies;

use App\Models\AuditLog;
use App\Models\User;

/** Le journal complet est réservé à la gestion sportive ; aucune autre abilité n'existe (ajout seul). */
class AuditLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function view(User $actor, AuditLog $model): bool
    {
        return $actor->isSportsManagement();
    }
}
