<?php

namespace App\Contracts;

use App\Models\Registration;
use App\Models\User;

/** Point d'extension appelé après la validation de l'annulation d'une inscription (notification et e-mail : Phase 8). */
interface RegistrationCancelledHandler
{
    public function handle(Registration $registration, User $actor): void;
}
