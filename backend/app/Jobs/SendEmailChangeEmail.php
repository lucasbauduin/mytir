<?php

namespace App\Jobs;

use App\Mail\EmailChangeMail;
use App\Models\EmailChangeRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/** Idempotent : ne rien envoyer si la demande est consommée, annulée ou expirée. Charge utile chiffrée (contient le jeton). */
class SendEmailChangeEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(private readonly int $requestId, private readonly string $token)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $request = EmailChangeRequest::with('user')->find($this->requestId);

        if ($request === null || ! $request->isUsable() || ! $request->user->isActive()) {
            return;
        }

        $url = config('account.frontend_url').'/changement-email?token='.$this->token;

        Mail::to($request->new_email)->send(new EmailChangeMail($request->user, $url, $request->expires_at));
    }

    public function failed(): void
    {
        report(new \RuntimeException('Échec d\'envoi de l\'e-mail de validation d\'adresse (demande '.$this->requestId.').'));
    }
}
