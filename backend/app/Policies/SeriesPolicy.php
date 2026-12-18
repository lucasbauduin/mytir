<?php

namespace App\Policies;

use App\Models\Series;
use App\Models\User;

class SeriesPolicy
{
    public function view(User $actor, Series $series): bool
    {
        return $actor->isSportsManagement() || $series->competitionDiscipline->competition->isVisibleToCompetitors();
    }

    public function update(User $actor, Series $series): bool
    {
        return $actor->isSportsManagement();
    }

    public function cancel(User $actor, Series $series): bool
    {
        return $actor->isSportsManagement();
    }

    public function delete(User $actor, Series $series): bool
    {
        return $actor->isSportsManagement();
    }
}
