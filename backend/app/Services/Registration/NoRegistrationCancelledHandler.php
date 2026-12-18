<?php

namespace App\Services\Registration;

use App\Contracts\RegistrationCancelledHandler;
use App\Models\Registration;
use App\Models\User;

class NoRegistrationCancelledHandler implements RegistrationCancelledHandler
{
    public function handle(Registration $registration, User $actor): void {}
}
