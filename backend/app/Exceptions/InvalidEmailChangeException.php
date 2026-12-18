<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Jeton inconnu, expiré, utilisé, remplacé, adresse devenue indisponible ou compte inactif : même réponse. */
class InvalidEmailChangeException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Ce lien de validation est invalide ou a expiré.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'EMAIL_CHANGE_INVALID'], 422);
    }
}
