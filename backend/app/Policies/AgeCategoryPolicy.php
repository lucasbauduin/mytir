<?php

namespace App\Policies;

use App\Models\AgeCategory;
use App\Models\User;

class AgeCategoryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function create(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function update(User $actor, AgeCategory $category): bool
    {
        return $actor->isSportsManagement();
    }
}
