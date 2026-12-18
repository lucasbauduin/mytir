<?php

namespace App\Services\Competition;

use App\Contracts\SeriesRegistrationInspector;
use App\Models\Series;

class NoSeriesRegistrationInspector implements SeriesRegistrationInspector
{
    public function confirmedCount(Series $series): int
    {
        return 0;
    }

    public function hasHistory(Series $series): bool
    {
        return false;
    }
}
