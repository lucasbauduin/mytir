<?php

namespace App\Services\Account;

use App\Enums\EmailType;
use App\Models\EmailChangeRequest;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Mail\EmailOutbox;
use Throwable;

/** Journalise et met en file les e-mails de compte ; un échec n'annule jamais l'opération validée. */
class AccountMailDispatcher
{
    public function __construct(private readonly EmailOutbox $outbox) {}

    public function invitation(UserInvitation $invitation, User $user, string $token): void
    {
        $this->safely(fn () => $this->outbox->enqueue(EmailType::Invitation, $user->email, $user, [
            'invitation_id' => $invitation->id,
            'token' => $token,
        ]));
    }

    public function passwordReset(User $user, string $token): void
    {
        $this->safely(fn () => $this->outbox->enqueue(EmailType::PasswordReset, $user->email, $user, [
            'user_id' => $user->id,
            'token' => $token,
        ]));
    }

    public function emailChange(EmailChangeRequest $request, User $user, string $token): void
    {
        $this->safely(fn () => $this->outbox->enqueue(EmailType::EmailChangeConfirmation, $request->new_email, $user, [
            'request_id' => $request->id,
            'token' => $token,
        ]));
    }

    public function emailChangedNotice(User $user, string $oldEmail, string $newEmail): void
    {
        $this->safely(fn () => $this->outbox->enqueue(EmailType::EmailChangedNotice, $oldEmail, $user, [
            'user_id' => $user->id,
            'new_email' => $newEmail,
        ]));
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
