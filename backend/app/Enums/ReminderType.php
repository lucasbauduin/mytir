<?php

namespace App\Enums;

/** Types de rappel (REGLES_METIER §10) : 7 jours avant, 48 heures avant, la veille au soir. */
enum ReminderType: string
{
    case SevenDays = 'SEVEN_DAYS';
    case FortyEightHours = 'FORTY_EIGHT_HOURS';
    case EveningBefore = 'EVENING_BEFORE';

    public function emailType(): EmailType
    {
        return match ($this) {
            self::SevenDays => EmailType::Reminder7Days,
            self::FortyEightHours => EmailType::Reminder48Hours,
            self::EveningBefore => EmailType::ReminderEveningBefore,
        };
    }
}
