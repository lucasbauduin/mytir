<?php

namespace App\Contracts;

use App\Models\Registration;
use App\Models\User;

/** Point d'extension appelé dans la transaction d'inscription, après sa création (notification et e-mail : Phase 8). */
interface RegistrationCreatedHandler
{
    public function handle(Registration $registration, User $actor): void;
}
