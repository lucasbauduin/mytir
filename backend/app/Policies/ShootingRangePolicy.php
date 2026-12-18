<?php

namespace App\Policies;

use App\Models\ShootingRange;
use App\Models\User;

class ShootingRangePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function view(User $actor, ShootingRange $model): bool
    {
        return $actor->isSportsManagement();
    }

    public function create(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function update(User $actor, ShootingRange $model): bool
    {
        return $actor->isSportsManagement();
    }
}
