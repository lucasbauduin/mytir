<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class TooManyLoginAttemptsException extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('Trop de tentatives de connexion. Réessayez plus tard.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'retry_after' => $this->retryAfter,
        ], 429, ['Retry-After' => (string) $this->retryAfter]);
    }
}
