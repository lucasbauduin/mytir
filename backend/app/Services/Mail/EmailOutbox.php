<?php

namespace App\Services\Mail;

use App\Enums\EmailStatus;
use App\Enums\EmailType;
use App\Jobs\DeliverEmail;
use App\Models\EmailLog;
use App\Models\User;
use Throwable;

/**
 * Point d'entrée unique des e-mails sortants : journalise (PENDING) dans la transaction métier appelante,
 * puis planifie l'envoi après validation de cette transaction. Un échec ne remonte jamais à l'opération métier.
 */
class EmailOutbox
{
    public function __construct(private readonly EmailDelivery $delivery) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{news_id?: int, registration_id?: int, competition_id?: int, subject_user_id?: int, cancelled_count?: int}  $references  liens métier conservés dans le journal (jamais de secret)
     */
    public function enqueue(EmailType $type, string $recipient, ?User $user, array $payload, array $references = []): ?EmailLog
    {
        try {
            $log = EmailLog::create([
                'user_id' => $user?->id,
                'news_id' => $references['news_id'] ?? null,
                'registration_id' => $references['registration_id'] ?? null,
                'competition_id' => $references['competition_id'] ?? null,
                'subject_user_id' => $references['subject_user_id'] ?? null,
                'cancelled_count' => $references['cancelled_count'] ?? null,
                'recipient' => mb_strtolower($recipient),
                'subject' => $type->subject(),
                'type' => $type,
                'status' => EmailStatus::Pending,
                'attempt_count' => 0,
            ]);
        } catch (Throwable $e) {
            report(new \RuntimeException('Journalisation d\'un e-mail impossible : '.$e::class));

            return null;
        }

        $this->dispatch($log, $payload);

        return $log;
    }

    /** @param  array<string, mixed>  $payload */
    public function dispatch(EmailLog $log, array $payload, int $maxAttempts = 3): void
    {
        try {
            DeliverEmail::dispatch($log->id, $payload, $maxAttempts);
        } catch (Throwable $e) {
            // Le message d'exception ne contient pas la charge utile.
            report(new \RuntimeException('Mise en file d\'un e-mail impossible : '.$e::class));

            try {
                $this->delivery->recordDispatchFailure($log->id, $e);
            } catch (Throwable) {
            }
        }
    }
}
