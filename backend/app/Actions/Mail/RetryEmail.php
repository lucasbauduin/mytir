<?php

namespace App\Actions\Mail;

use App\Enums\EmailStatus;
use App\Exceptions\DomainRuleException;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Mail\EmailOutbox;
use App\Services\Mail\EmailRetryPreparer;
use Illuminate\Support\Facades\DB;

/** Relance manuelle d'un e-mail FAILED : une nouvelle tentative sur le même `email_logs`, sans nouveau journal. */
class RetryEmail
{
    public const NOT_RETRYABLE_CODE = 'EMAIL_NOT_RETRYABLE';

    public function __construct(
        private readonly EmailRetryPreparer $preparer,
        private readonly EmailOutbox $outbox,
        private readonly AuditTrail $audit,
    ) {}

    /** @throws DomainRuleException */
    public function __invoke(User $actor, EmailLog $log): EmailLog
    {
        return DB::transaction(function () use ($actor, $log) {
            // Le verrou sérialise les relances : un second appel voit PENDING et est refusé.
            $log = EmailLog::whereKey($log->id)->lockForUpdate()->firstOrFail();

            if ($log->status !== EmailStatus::Failed) {
                throw new DomainRuleException('Seul un e-mail en échec peut être relancé.', self::NOT_RETRYABLE_CODE);
            }

            $payload = $this->preparer->prepare($log, $actor);

            $log->update(['status' => EmailStatus::Pending]);

            $this->audit->record($actor, 'EMAIL_RETRIED', 'email_log', $log->uuid, 'Relance manuelle d\'un e-mail en échec.',
                ['status' => EmailStatus::Failed->value, 'attempt_count' => $log->attempt_count],
                ['status' => EmailStatus::Pending->value, 'type' => $log->type->value]);

            // Une seule tentative : un nouvel échec repasse l'e-mail en FAILED.
            $this->outbox->dispatch($log, $payload, 1);

            return $log->refresh();
        });
    }
}
