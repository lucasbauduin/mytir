<?php

namespace App\Actions\Profile;

use App\Exceptions\InvalidEmailChangeException;
use App\Mail\EmailChangedNoticeMail;
use App\Models\AuditLog;
use App\Models\EmailChangeRequest;
use App\Models\User;
use App\Services\Account\InvitationToken;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ConfirmEmailChange
{
    /** @throws InvalidEmailChangeException */
    public function __invoke(string $token): User
    {
        try {
            [$user, $oldEmail] = DB::transaction(function () use ($token) {
                $request = EmailChangeRequest::where('token_hash', InvitationToken::hash($token))->lockForUpdate()->first();
                if ($request === null) {
                    throw new InvalidEmailChangeException;
                }

                // Ordre de verrouillage stable : demande puis utilisateur.
                $user = User::whereKey($request->user_id)->lockForUpdate()->firstOrFail();

                if (! $request->isUsable() || ! $user->isActive() || User::where('email', $request->new_email)->exists()) {
                    throw new InvalidEmailChangeException;
                }

                $oldEmail = $user->email;
                $user->forceFill(['email' => $request->new_email, 'email_verified_at' => now()])->save();
                $request->update(['consumed_at' => now()]);
                EmailChangeRequest::where('user_id', $user->id)->whereNull('consumed_at')->whereNull('cancelled_at')
                    ->update(['cancelled_at' => now()]);

                AuditLog::create([
                    'actor_id' => $user->id,
                    'action' => 'EMAIL_CHANGED',
                    'entity_type' => 'user',
                    'entity_id' => $user->uuid,
                    'description' => 'Changement d\'adresse e-mail validé.',
                    'old_values' => ['email' => $oldEmail],
                    'new_values' => ['email' => $user->email],
                ]);

                return [$user, $oldEmail];
            });
        } catch (UniqueConstraintViolationException) {
            throw new InvalidEmailChangeException;
        }

        $this->notifyOldAddress($user, $oldEmail);

        return $user;
    }

    /** Un échec d'envoi n'annule jamais le changement validé. */
    private function notifyOldAddress(User $user, string $oldEmail): void
    {
        try {
            Mail::to($oldEmail)->queue(new EmailChangedNoticeMail($user, $user->email));
        } catch (Throwable $e) {
            report(new \RuntimeException('Notification de changement d\'e-mail impossible : '.$e::class));
        }
    }
}
