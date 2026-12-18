<?php

namespace App\Actions\Registration;

use App\Contracts\RegistrationCancelledHandler;
use App\Enums\RegistrationCancellationReason;
use App\Enums\RegistrationStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use App\Services\Registration\ExceptionalCorrection;
use App\Services\Registration\RegistrationCancellation;
use Illuminate\Support\Facades\DB;

/** Annulation d'une inscription par le compétiteur ou la gestion sportive, REGLES_METIER §7.3, §7.5 et §7.6. */
class CancelRegistration
{
    public function __construct(
        private readonly RegistrationCancellation $cancellation,
        private readonly RegistrationCancelledHandler $cancelled,
        private readonly ExceptionalCorrection $correction,
    ) {}

    /**
     * Ordre de verrouillage stable : compétition, série, compétiteur, puis inscription. Les contrôles sont
     * lus après l'obtention des verrous. Après la clôture, seule la gestion sportive peut annuler,
     * par correction exceptionnelle justifiée (§7.5).
     *
     * @throws DomainRuleException
     */
    public function __invoke(User $actor, Registration $target, ?string $comment = null, ?string $justification = null): Registration
    {
        $competitionId = $target->series->competitionDiscipline->competition_id;

        $registration = DB::transaction(function () use ($actor, $target, $competitionId, $comment, $justification) {
            $competition = Competition::query()->whereKey($competitionId)->lockForUpdate()->firstOrFail();
            Series::query()->whereKey($target->series_id)->lockForUpdate()->firstOrFail();
            User::query()->whereKey($target->user_id)->lockForUpdate()->firstOrFail();
            $registration = Registration::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($registration->status !== RegistrationStatus::Confirmed) {
                throw new DomainRuleException('Cette inscription est déjà annulée.', 'REGISTRATION_ALREADY_CANCELLED');
            }
            $corrected = $this->correction->resolve($competition, $actor, $justification);

            $byOwner = $actor->id === $registration->user_id;
            $this->cancellation->cancel(
                $registration, $actor,
                $byOwner ? RegistrationCancellationReason::UserRequest : RegistrationCancellationReason::ManagementRequest,
                $actor->isSportsManagement() ? $comment : null,
                $byOwner ? 'Annulation d\'une inscription par le compétiteur.' : 'Annulation d\'une inscription par la gestion sportive.',
            );
            if ($corrected) {
                $this->correction->audit($actor, $registration, $competition, 'CANCEL', $justification, ['competitor_id' => $registration->user->uuid, 'series_id' => $registration->series->uuid]);
            }

            $this->cancelled->handle($registration, $actor);

            return $registration;
        });

        return $registration;
    }
}
