<?php

namespace App\Services\Registration;

use App\Contracts\RegistrationSeriesChangedHandler;
use App\Models\Registration;
use App\Models\User;

class NoRegistrationSeriesChangedHandler implements RegistrationSeriesChangedHandler
{
    public function handle(Registration $registration, Registration $previous, User $actor): void {}
}
