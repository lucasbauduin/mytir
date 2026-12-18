<?php

namespace App\Actions\Profile;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Auth\PasswordConfirmer;
use Illuminate\Support\Facades\DB;

class ChangePassword
{
    public function __construct(private readonly PasswordConfirmer $confirmer) {}

    /** Mot de passe actuel requis ; les autres sessions du compte sont révoquées (décision à valider). */
    public function __invoke(User $user, string $current, string $new, string $currentSessionId, string $ip): void
    {
        $this->confirmer->confirm($user, $current, $ip, 'current_password');

        DB::transaction(function () use ($user, $new, $currentSessionId) {
            $user->update(['password' => $new]);
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $currentSessionId)->delete();

            AuditLog::create([
                'actor_id' => $user->id,
                'action' => 'PASSWORD_CHANGED',
                'entity_type' => 'user',
                'entity_id' => $user->uuid,
                'description' => 'Changement du mot de passe depuis le profil.',
            ]);
        });
    }
}
