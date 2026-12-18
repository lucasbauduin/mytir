<?php

namespace App\Enums;

/** Statuts d'inscription, MODELE_DE_DONNEES §3.11. */
enum RegistrationStatus: string
{
    case Confirmed = 'CONFIRMED';
    case Cancelled = 'CANCELLED';
}
