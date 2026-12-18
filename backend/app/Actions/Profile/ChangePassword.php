<?php

namespace App\Actions\Profile;

use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Auth\PasswordConfirmer;
use Illuminate\Support\Facades\DB;

class ChangePassword
{
    public function __construct(private readonly PasswordConfirmer $confirmer, private readonly AuditTrail $audit) {}

    /** Mot de passe actuel requis ; les autres sessions du compte sont révoquées (décision à valider). */
    public function __invoke(User $user, string $current, string $new, string $currentSessionId, string $ip): void
    {
        $this->confirmer->confirm($user, $current, $ip, 'current_password');

        DB::transaction(function () use ($user, $new, $currentSessionId) {
            $user->update(['password' => $new]);
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $currentSessionId)->delete();

            $this->audit->record($user, 'PASSWORD_CHANGED', 'user', $user->uuid, 'Changement du mot de passe depuis le profil.');
        });
    }
}
