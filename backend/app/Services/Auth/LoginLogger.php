<?php

namespace App\Services\Auth;

use App\Enums\LoginEventType;
use App\Models\LoginLog;
use App\Models\User;

/** Journal de connexion : jamais de mot de passe ni de jeton. */
class LoginLogger
{
    public function record(LoginEventType $event, string $email, string $ip, ?string $userAgent, ?User $user): void
    {
        LoginLog::create([
            'user_id' => $user?->id,
            'email_attempted' => mb_substr($email, 0, 254),
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'event_type' => $event,
        ]);
    }
}
