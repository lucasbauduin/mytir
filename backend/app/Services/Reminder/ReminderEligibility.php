<?php

namespace App\Services\Reminder;

use App\Enums\CompetitionStatus;
use App\Enums\RegistrationStatus;
use App\Models\Registration;

/** Un rappel n'a de sens que pour une inscription confirmée d'une série non annulée d'une compétition en cours. */
class ReminderEligibility
{
    /** @var list<CompetitionStatus> */
    public const COMPETITION_STATUSES = [
        CompetitionStatus::Published,
        CompetitionStatus::RegistrationsOpen,
        CompetitionStatus::RegistrationsClosed,
    ];

    public function isEligible(Registration $registration): bool
    {
        $registration->loadMissing('user', 'series.competitionDiscipline.competition');
        $series = $registration->series;

        return $registration->status === RegistrationStatus::Confirmed
            && $registration->user->isActive()
            && ! $series->is_cancelled
            && in_array($series->competitionDiscipline->competition->status, self::COMPETITION_STATUSES, true);
    }
}
