<?php

namespace App\Services\Account;

use App\Jobs\SendEmailChangeEmail;
use App\Jobs\SendInvitationEmail;
use App\Jobs\SendPasswordResetEmail;
use Throwable;

/** Met les e-mails en queue ; un échec d'envoi ou de mise en queue n'annule jamais l'opération validée. */
class AccountMailDispatcher
{
    public function invitation(int $invitationId, string $token): void
    {
        $this->safely(fn () => SendInvitationEmail::dispatch($invitationId, $token));
    }

    public function passwordReset(int $userId, string $token): void
    {
        $this->safely(fn () => SendPasswordResetEmail::dispatch($userId, $token));
    }

    public function emailChange(int $requestId, string $token): void
    {
        $this->safely(fn () => SendEmailChangeEmail::dispatch($requestId, $token));
    }

    private function safely(callable $dispatch): void
    {
        try {
            $dispatch();
        } catch (Throwable $e) {
            // Le message d'exception ne contient pas le jeton (payload non journalisé).
            report(new \RuntimeException('Mise en queue ou envoi d\'un e-mail de compte impossible : '.$e::class));
        }
    }
}
