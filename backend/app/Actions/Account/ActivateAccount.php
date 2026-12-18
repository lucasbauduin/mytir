<?php

namespace App\Actions\Account;

use App\Enums\UserStatus;
use App\Exceptions\InvitationTokenException;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Account\InvitationToken;
use Illuminate\Support\Facades\DB;

class ActivateAccount
{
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

            AuditLog::create([
                'actor_id' => $user->id,
                'action' => 'USER_ACTIVATED',
                'entity_type' => 'user',
                'entity_id' => $user->uuid,
                'description' => 'Activation du compte par l\'utilisateur invité.',
                'old_values' => ['status' => UserStatus::Invited->value],
                'new_values' => ['status' => UserStatus::Active->value],
            ]);

            return $user;
        });
    }
}
