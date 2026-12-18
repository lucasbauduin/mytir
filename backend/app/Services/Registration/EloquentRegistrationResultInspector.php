<?php

namespace App\Services\Registration;

use App\Contracts\RegistrationResultInspector;
use App\Models\Registration;
use App\Models\Result;

class EloquentRegistrationResultInspector implements RegistrationResultInspector
{
    public function hasResult(Registration $registration): bool
    {
        return Result::query()->where('registration_id', $registration->id)->exists();
    }
}
