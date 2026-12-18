<?php

namespace App\Policies;

use App\Models\News;
use App\Models\User;

class NewsPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function view(User $actor, News $news): bool
    {
        return $actor->isSportsManagement() || $news->isVisibleToCompetitors();
    }

    public function create(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function update(User $actor, News $news): bool
    {
        return $actor->isSportsManagement();
    }

    public function manageLifecycle(User $actor, News $news): bool
    {
        return $actor->isSportsManagement();
    }
}
