<?php

namespace App\Services\Account;

/** Identifiant opaque d'une session : l'identifiant réel de session n'est jamais exposé. */
class SessionHandle
{
    public static function for(string $sessionId): string
    {
        return substr(hash_hmac('sha256', $sessionId, (string) config('app.key')), 0, 40);
    }
}
