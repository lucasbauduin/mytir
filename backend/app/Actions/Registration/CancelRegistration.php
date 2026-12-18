<?php

namespace App\Actions\Registration;

use App\Contracts\RegistrationCancelledHandler;
use App\Enums\CompetitionStatus;
use App\Enums\RegistrationCancellationReason;
use App\Enums\RegistrationStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use App\Services\Registration\RegistrationCancellation;
use Illuminate\Support\Facades\DB;

/** Annulation d'une inscription par le compétiteur ou la gestion sportive, REGLES_METIER §7.3, §7.5 et §7.6. */
class CancelRegistration
{
    public function __construct(
        private readonly RegistrationCancellation $cancellation,
        private readonly RegistrationCancelledHandler $cancelled,
    ) {}

    /**
     * Ordre de verrouillage stable : compétition, série, compétiteur, puis inscription. Les contrôles sont
     * lus après l'obtention des verrous. Hors ouverture des inscriptions, la gestion sportive passe par la
     * correction exceptionnelle (lot C).
     *
     * @throws DomainRuleException
     */
    public function __invoke(User $actor, Registration $target, ?string $comment = null): Registration
    {
        $competitionId = $target->series->competitionDiscipline->competition_id;

        $registration = DB::transaction(function () use ($actor, $target, $competitionId, $comment) {
            $competition = Competition::query()->whereKey($competitionId)->lockForUpdate()->firstOrFail();
            Series::query()->whereKey($target->series_id)->lockForUpdate()->firstOrFail();
            User::query()->whereKey($target->user_id)->lockForUpdate()->firstOrFail();
            $registration = Registration::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($registration->status !== RegistrationStatus::Confirmed) {
                throw new DomainRuleException('Cette inscription est déjà annulée.', 'REGISTRATION_ALREADY_CANCELLED');
            }
            if ($competition->status !== CompetitionStatus::RegistrationsOpen) {
                throw new DomainRuleException('Les inscriptions ne sont pas ouvertes pour cette compétition.', 'REGISTRATION_NOT_OPEN');
            }

            $byOwner = $actor->id === $registration->user_id;
            $this->cancellation->cancel(
                $registration, $actor,
                $byOwner ? RegistrationCancellationReason::UserRequest : RegistrationCancellationReason::ManagementRequest,
                $actor->isSportsManagement() ? $comment : null,
                $byOwner ? 'Annulation d\'une inscription par le compétiteur.' : 'Annulation d\'une inscription par la gestion sportive.',
            );

            return $registration;
        });

        $this->cancelled->handle($registration, $actor);

        return $registration;
    }
}
