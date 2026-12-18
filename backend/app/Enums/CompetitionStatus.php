<?php

namespace App\Enums;

/** Statuts et transitions validés, REGLES_METIER §5.2. */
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

    /** @return list<self> */
    public function allowedTargets(): array
    {
        return match ($this) {
            self::Draft => [self::Published, self::Cancelled],
            self::Published => [self::RegistrationsOpen, self::Draft, self::Cancelled],
            self::RegistrationsOpen => [self::RegistrationsClosed, self::Cancelled],
            self::RegistrationsClosed => [self::RegistrationsOpen, self::Finished, self::Cancelled],
            self::Finished, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTargets(), true);
    }
}
