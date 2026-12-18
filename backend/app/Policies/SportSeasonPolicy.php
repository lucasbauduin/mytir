<?php

namespace App\Policies;

use App\Models\SportSeason;
use App\Models\User;

/** Saisons et règles de catégorie : réservées à la gestion sportive. */
class SportSeasonPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function view(User $actor, SportSeason $season): bool
    {
        return $actor->isSportsManagement();
    }

    public function create(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function update(User $actor, SportSeason $season): bool
    {
        return $actor->isSportsManagement();
    }

    public function manageRules(User $actor, SportSeason $season): bool
    {
        return $actor->isSportsManagement();
    }
}
