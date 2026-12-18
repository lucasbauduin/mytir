<?php

namespace App\Contracts;

use App\Models\Registration;
use App\Models\User;

/** Point d'extension appelé dans la transaction d'annulation, après l'annulation (notification et e-mail : Phase 8). */
interface RegistrationCancelledHandler
{
    public function handle(Registration $registration, User $actor): void;
}
