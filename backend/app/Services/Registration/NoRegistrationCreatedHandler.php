<?php

namespace App\Services\Registration;

use App\Contracts\RegistrationCreatedHandler;
use App\Models\Registration;
use App\Models\User;

class NoRegistrationCreatedHandler implements RegistrationCreatedHandler
{
    public function handle(Registration $registration, User $actor): void {}
}
