<?php

namespace App\Services\Registration;

use App\Contracts\RegistrationResultInspector;
use App\Models\Registration;

class NoRegistrationResultInspector implements RegistrationResultInspector
{
    public function hasResult(Registration $registration): bool
    {
        return false;
    }
}
