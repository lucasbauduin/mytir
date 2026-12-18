<?php

namespace App\Contracts;

use App\Models\Registration;
use App\Models\User;

/** Point d'extension appelé après la validation d'une inscription (e-mails et notifications : Phase 8). */
interface RegistrationCreatedHandler
{
    public function handle(Registration $registration, User $actor): void;
}
