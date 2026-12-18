<?php

namespace App\Jobs;

use App\Models\EmailLog;
use App\Services\Mail\EmailDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Envoie un e-mail journalisé. Rejouable : sans effet si l'e-mail est déjà SENT.
 * Charge utile chiffrée (peut contenir un jeton à usage unique, jamais stocké dans `email_logs`).
 */
class DeliverEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @param  array<string, mixed>  $payload */
    public function __construct(private readonly int $emailLogId, private readonly array $payload, int $maxAttempts = 3)
    {
        $this->tries = $maxAttempts;
        $this->afterCommit();
    }

    public function handle(EmailDelivery $delivery): void
    {
        $delivery->attempt($this->emailLogId, $this->payload, $this->attempts() >= $this->tries);
    }

    public function failed(?Throwable $exception = null): void
    {
        app(EmailDelivery::class)->markFailed($this->emailLogId);

        report(new \RuntimeException('Échec définitif d\'envoi d\'un e-mail (journal '.EmailLog::whereKey($this->emailLogId)->value('uuid').').'));
    }
}
