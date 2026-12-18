<?php

namespace App\Jobs;

use App\Enums\UserStatus;
use App\Mail\InvitationMail;
use App\Models\UserInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/** Idempotent : ne rien envoyer si l'invitation est acceptée, expirée ou remplacée. Charge utile chiffrée (contient le jeton). */
class SendInvitationEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(private readonly int $invitationId, private readonly string $token)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $invitation = UserInvitation::with('user')->find($this->invitationId);

        if ($invitation === null || ! $invitation->isUsable() || $invitation->user->status !== UserStatus::Invited) {
            return;
        }

        $url = config('account.frontend_url').'/activation?token='.$this->token;

        Mail::to($invitation->user->email)->send(new InvitationMail($invitation->user, $url, $invitation->expires_at));
    }

    public function failed(): void
    {
        report(new \RuntimeException('Échec d\'envoi de l\'e-mail d\'invitation (invitation '.$this->invitationId.').'));
    }
}
