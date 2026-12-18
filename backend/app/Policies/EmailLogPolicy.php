<?php

namespace App\Policies;

use App\Models\EmailLog;
use App\Models\User;

class EmailLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    public function view(User $actor, EmailLog $model): bool
    {
        return $actor->isSportsManagement();
    }

    public function retry(User $actor, EmailLog $model): bool
    {
        return $actor->isSportsManagement();
    }
}
