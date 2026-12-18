<?php

namespace App\Services\Registration;

use App\Enums\CompetitionStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\User;
use App\Services\Audit\AuditTrail;

/**
 * Fenêtre d'inscription et correction exceptionnelle après clôture (REGLES_METIER §7.5 et §7.9).
 * À appeler dans la transaction, après le verrou de la compétition.
 */
class ExceptionalCorrection
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * Retourne true si l'opération est une correction exceptionnelle autorisée (compétition clôturée,
     * justification fournie par la gestion sportive).
     *
     * @throws DomainRuleException
     */
    public function resolve(Competition $competition, User $actor, ?string $justification): bool
    {
        $status = $competition->status;

        if ($justification === null) {
            if ($status !== CompetitionStatus::RegistrationsOpen) {
                throw new DomainRuleException('Les inscriptions ne sont pas ouvertes pour cette compétition.', 'REGISTRATION_NOT_OPEN');
            }

            return false;
        }

        if (! $actor->isSportsManagement() || $status === CompetitionStatus::RegistrationsOpen) {
            throw new DomainRuleException('La correction exceptionnelle n\'est possible que pour une compétition aux inscriptions closes.', 'REGISTRATION_CORRECTION_NOT_APPLICABLE');
        }
        if ($status !== CompetitionStatus::RegistrationsClosed) {
            throw new DomainRuleException('Aucune correction exceptionnelle n\'est possible pour cette compétition.', 'REGISTRATION_CORRECTION_NOT_ALLOWED');
        }

        return true;
    }

    /** @param  array<string, mixed>  $details */
    public function audit(User $actor, Registration $registration, Competition $competition, string $operation, string $justification, array $details = []): void
    {
        $this->audit->record(
            $actor, 'REGISTRATION_CORRECTION', 'registration', $registration->uuid,
            'Correction exceptionnelle d\'une inscription après la clôture des inscriptions.',
            null,
            ['operation' => $operation, 'justification' => $justification, 'competition_id' => $competition->uuid, ...$details],
            $registration->user,
        );
    }
}
