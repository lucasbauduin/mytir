<?php

namespace App\Policies;

use App\Models\User;

class StatsPolicy
{
    public function view(User $actor): bool
    {
        return $actor->isSportsManagement();
    }
}
