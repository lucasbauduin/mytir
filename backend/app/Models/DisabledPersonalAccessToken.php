<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken;

/**
 * L'authentification par jeton n'est pas utilisée (SPA à session) : aucune table de jetons n'existe,
 * un en-tête Bearer doit donc être ignoré (401) et non provoquer une erreur SQL (500).
 */
class DisabledPersonalAccessToken extends PersonalAccessToken
{
    public static function findToken($token)
    {
        return null;
    }
}
