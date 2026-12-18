<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionRegistrationInspector;
use App\Models\Competition;

class NoRegistrationInspector implements CompetitionRegistrationInspector
{
    public function hasRegistrations(Competition $competition): bool
    {
        return false;
    }
}
