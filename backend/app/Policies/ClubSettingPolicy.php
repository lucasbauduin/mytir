<?php

namespace App\Policies;

use App\Models\ClubSetting;
use App\Models\User;

class ClubSettingPolicy
{
    public function view(User $actor, ClubSetting $model): bool
    {
        return $actor->isSportsManagement();
    }

    public function update(User $actor, ClubSetting $model): bool
    {
        return $actor->isSportsManagement();
    }
}
