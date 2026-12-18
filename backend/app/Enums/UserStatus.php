<?php

namespace App\Enums;

enum UserStatus: string
{
    case Invited = 'INVITED';
    case Active = 'ACTIVE';
    case Disabled = 'DISABLED';

    public function canAuthenticate(): bool
    {
        return $this === self::Active;
    }
}
