<?php

namespace App\Enums;

enum Role: string
{
    case SportsManagement = 'SPORTS_MANAGEMENT';
    case Competitor = 'COMPETITOR';

    /** Durée d'inactivité (minutes) avant déconnexion, REGLES_METIER §2. */
    public function inactivityTimeoutMinutes(): int
    {
        return match ($this) {
            self::SportsManagement => 30,
            self::Competitor => 120,
        };
    }
}
