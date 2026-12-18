<?php

namespace App\Services\Reminder;

use App\Enums\ReminderType;
use App\Models\Series;
use Carbon\CarbonImmutable;

/**
 * Échéances des rappels, calculées depuis le début de la série en Europe/Paris (fuseau métier).
 * Les jours sont calendaires (même heure locale, y compris à un changement d'heure) ; les 48 heures sont écoulées ;
 * la veille au soir est 18:00 heure locale la veille.
 */
class ReminderSchedule
{
    public const EVENING_HOUR = 18;

    public function startsAt(Series $series): CarbonImmutable
    {
        return CarbonImmutable::parse($series->date->format('Y-m-d').' '.$series->startTime(), config('app.timezone'));
    }

    public function dueAt(Series $series, ReminderType $type): CarbonImmutable
    {
        $start = $this->startsAt($series);

        return match ($type) {
            ReminderType::SevenDays => $start->subDays(7),
            ReminderType::FortyEightHours => $start->subHours(48),
            ReminderType::EveningBefore => $start->subDay()->setTime(self::EVENING_HOUR, 0),
        };
    }
}
