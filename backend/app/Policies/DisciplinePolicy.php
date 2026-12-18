<?php

namespace App\Policies;

use App\Models\Discipline;
use App\Models\User;

class DisciplinePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function view(User $actor, Discipline $model): bool
    {
        return $actor->isSportsManagement();
    }

    public function create(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function update(User $actor, Discipline $model): bool
    {
        return $actor->isSportsManagement();
    }
}
