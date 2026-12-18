<?php

namespace App\Actions\Profile;

use App\Models\AuditLog;
use App\Models\EmailChangeRequest;
use App\Models\User;
use App\Services\Account\AccountMailDispatcher;
use App\Services\Account\InvitationToken;
use Illuminate\Support\Facades\DB;

class RequestEmailChange
{
    public function __construct(private readonly AccountMailDispatcher $mails) {}

    /**
     * Réponse identique que l'adresse soit libre ou déjà utilisée : aucun lien n'est envoyé dans ce cas.
     * Une nouvelle demande annule les précédentes.
     */
    public function __invoke(User $user, string $newEmail): void
    {
        $newEmail = mb_strtolower(trim($newEmail));

        DB::transaction(function () use ($user, $newEmail) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            EmailChangeRequest::where('user_id', $user->id)->whereNull('consumed_at')->whereNull('cancelled_at')
                ->update(['cancelled_at' => now()]);

            if (User::where('email', $newEmail)->exists()) {
                return;
            }

            $token = InvitationToken::generate();
            $request = EmailChangeRequest::create([
                'user_id' => $user->id,
                'new_email' => $newEmail,
                'token_hash' => InvitationToken::hash($token),
                'expires_at' => now()->addHours((int) config('account.email_change_ttl_hours')),
            ]);

            AuditLog::create([
                'actor_id' => $user->id,
                'action' => 'EMAIL_CHANGE_REQUESTED',
                'entity_type' => 'user',
                'entity_id' => $user->uuid,
                'description' => 'Demande de changement d\'adresse e-mail (en attente de validation).',
                'old_values' => ['email' => $user->email],
                'new_values' => ['pending_email' => $newEmail],
            ]);

            $this->mails->emailChange($request, $user, $token);
        });
    }
}
