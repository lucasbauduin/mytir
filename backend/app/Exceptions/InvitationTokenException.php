<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class InvitationTokenException extends RuntimeException
{
    private const MESSAGES = [
        'INVITATION_INVALID' => 'Ce lien d\'activation est invalide.',
        'INVITATION_EXPIRED' => 'Ce lien d\'activation a expiré ou a été remplacé. Demandez une nouvelle invitation à la gestion sportive.',
        'INVITATION_USED' => 'Ce lien d\'activation a déjà été utilisé.',
    ];

    private function __construct(public readonly string $reason)
    {
        parent::__construct(self::MESSAGES[$reason]);
    }

    public static function invalid(): self
    {
        return new self('INVITATION_INVALID');
    }

    public static function expired(): self
    {
        return new self('INVITATION_EXPIRED');
    }

    public static function used(): self
    {
        return new self('INVITATION_USED');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => $this->reason], 422);
    }
}
