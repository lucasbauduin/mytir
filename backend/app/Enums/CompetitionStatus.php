<?php

namespace App\Enums;

/** Statuts REGLES_METIER §5.2 ; les transitions relèvent du lot B. */
enum CompetitionStatus: string
{
    case Draft = 'DRAFT';
    case Published = 'PUBLISHED';
    case RegistrationsOpen = 'REGISTRATIONS_OPEN';
    case RegistrationsClosed = 'REGISTRATIONS_CLOSED';
    case Finished = 'FINISHED';
    case Cancelled = 'CANCELLED';

    public function isFinal(): bool
    {
        return $this === self::Finished || $this === self::Cancelled;
    }
}
