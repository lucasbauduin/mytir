<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Jeton de réinitialisation invalide, expiré, utilisé ou compte non éligible : même réponse dans tous les cas. */
class InvalidPasswordResetException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Ce lien de réinitialisation est invalide ou a expiré.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'RESET_INVALID'], 422);
    }
}
