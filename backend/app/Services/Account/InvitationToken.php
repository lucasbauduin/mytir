<?php

namespace App\Services\Account;

/** Jeton d'invitation : 256 bits aléatoires, seul le SHA-256 est stocké (haute entropie, recherche par égalité). */
class InvitationToken
{
    public static function generate(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
