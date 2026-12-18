<?php

namespace App\Services\Registration;

use App\Contracts\CompetitionRegistrationInspector;
use App\Contracts\SeriesRegistrationInspector;
use App\Enums\RegistrationStatus;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\Series;

class RegistrationInspector implements CompetitionRegistrationInspector, SeriesRegistrationInspector
{
    public function confirmedCount(Series $series): int
    {
        return Registration::query()->where('series_id', $series->id)->where('status', RegistrationStatus::Confirmed->value)->count();
    }

    public function hasHistory(Series $series): bool
    {
        return Registration::query()->where('series_id', $series->id)->exists();
    }

    public function hasRegistrations(Competition $competition): bool
    {
        return Registration::query()
            ->whereHas('series.competitionDiscipline', fn ($q) => $q->where('competition_id', $competition->id))
            ->exists();
    }
}
