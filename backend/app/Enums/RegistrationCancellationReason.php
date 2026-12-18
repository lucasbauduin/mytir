<?php

namespace App\Enums;

/** Motifs d'annulation d'une inscription, REGLES_METIER §7.3. */
enum RegistrationCancellationReason: string
{
    case UserRequest = 'USER_REQUEST';
    case ManagementRequest = 'MANAGEMENT_REQUEST';
    case SeriesCancelled = 'SERIES_CANCELLED';
    case CompetitionCancelled = 'COMPETITION_CANCELLED';

    /** Origine affichée au compétiteur, sans identifier le gestionnaire (§13). */
    public function origin(): string
    {
        return match ($this) {
            self::UserRequest => 'COMPETITOR',
            self::ManagementRequest => 'SPORTS_MANAGEMENT',
            self::SeriesCancelled, self::CompetitionCancelled => 'SYSTEM',
        };
    }
}
