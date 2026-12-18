<?php

namespace App\Policies;

use App\Models\Competition;
use App\Models\User;

class CompetitionPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function view(User $actor, Competition $competition): bool
    {
        return $actor->isSportsManagement() || $competition->isVisibleToCompetitors();
    }

    public function create(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function update(User $actor, Competition $competition): bool
    {
        return $actor->isSportsManagement();
    }

    public function manageLifecycle(User $actor, Competition $competition): bool
    {
        return $actor->isSportsManagement();
    }

    public function createSeries(User $actor, Competition $competition): bool
    {
        return $actor->isSportsManagement();
    }
}
