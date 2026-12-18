<?php

namespace App\Actions\Account;

use App\Enums\UserStatus;
use App\Exceptions\InvitationTokenException;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Account\InvitationToken;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class ActivateAccount
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @throws InvitationTokenException jeton inconnu, expiré/remplacé ou déjà utilisé */
    public function __invoke(string $token, string $password): User
    {
        return DB::transaction(function () use ($token, $password) {
            $invitation = UserInvitation::where('token_hash', InvitationToken::hash($token))->lockForUpdate()->first();

            if ($invitation === null) {
                throw InvitationTokenException::invalid();
            }
            if ($invitation->accepted_at !== null) {
                throw InvitationTokenException::used();
            }
            if (! $invitation->expires_at->isFuture()) {
                throw InvitationTokenException::expired();
            }

            $user = User::whereKey($invitation->user_id)->lockForUpdate()->firstOrFail();
            if ($user->status !== UserStatus::Invited) {
                throw InvitationTokenException::invalid();
            }

            $user->update(['password' => $password, 'status' => UserStatus::Active]);
            $invitation->update(['accepted_at' => now()]);

            $this->audit->record(
                $user, 'USER_ACTIVATED', 'user', $user->uuid, 'Activation du compte par l\'utilisateur invité.',
                ['status' => UserStatus::Invited->value], ['status' => UserStatus::Active->value],
            );

            return $user;
        });
    }
}
