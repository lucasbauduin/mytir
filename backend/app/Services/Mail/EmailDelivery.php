<?php

namespace App\Services\Mail;

use App\Enums\EmailStatus;
use App\Models\EmailAttempt;
use App\Models\EmailLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Effectue une tentative d'envoi et la trace ; l'état de l'e-mail est dérivé des tentatives. */
class EmailDelivery
{
    public const ABANDONED_REASON = 'Envoi abandonné : la demande n\'est plus valable.';

    public function __construct(private readonly EmailComposer $composer) {}

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws Throwable relance l'échec d'envoi pour que la file applique ses tentatives automatiques
     */
    public function attempt(int $emailLogId, array $payload, bool $final): void
    {
        $log = EmailLog::find($emailLogId);

        if ($log === null || $log->status === EmailStatus::Sent) {
            return;
        }

        try {
            $mail = $this->composer->compose($log, $payload);

            if ($mail === null) {
                $this->record($emailLogId, EmailStatus::Failed, self::ABANDONED_REASON, EmailStatus::Failed);

                return;
            }

            Mail::to($log->recipient)->send($mail);
        } catch (Throwable $e) {
            $this->record($emailLogId, EmailStatus::Failed, FailureReason::from($e), $final ? EmailStatus::Failed : EmailStatus::Pending);

            throw $e;
        }

        $this->record($emailLogId, EmailStatus::Sent, null, EmailStatus::Sent);
    }

    /** Marque FAILED un e-mail dont la file a épuisé ses tentatives (filet de sécurité). */
    public function markFailed(int $emailLogId): void
    {
        EmailLog::whereKey($emailLogId)->where('status', EmailStatus::Pending->value)
            ->update(['status' => EmailStatus::Failed->value]);
    }

    public function recordDispatchFailure(int $emailLogId, Throwable $e): void
    {
        $this->record($emailLogId, EmailStatus::Failed, 'Mise en file impossible : '.FailureReason::from($e), EmailStatus::Failed);
    }

    private function record(int $emailLogId, EmailStatus $attemptStatus, ?string $reason, EmailStatus $logStatus): void
    {
        DB::transaction(function () use ($emailLogId, $attemptStatus, $reason, $logStatus) {
            $log = EmailLog::whereKey($emailLogId)->lockForUpdate()->firstOrFail();

            EmailAttempt::create([
                'email_log_id' => $log->id,
                'status' => $attemptStatus->value,
                'failure_reason' => $reason,
                'attempted_at' => now(),
            ]);

            $log->update([
                'status' => $logStatus,
                'attempt_count' => $log->attempts()->count(),
                'error_message' => $logStatus === EmailStatus::Sent ? null : $reason,
                'sent_at' => $logStatus === EmailStatus::Sent ? now() : $log->sent_at,
            ]);
        });
    }
}
