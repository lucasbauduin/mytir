<?php

namespace App\Contracts;

use App\Models\Registration;
use App\Models\User;

/** Point d'extension appelé dans la transaction de changement de série, après sa création (confirmation et e-mail : Phase 8). */
interface RegistrationSeriesChangedHandler
{
    public function handle(Registration $registration, Registration $previous, User $actor): void;
}
