<?php

namespace App\Services\Registration;

use App\Enums\RegistrationCancellationReason;
use App\Enums\RegistrationStatus;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Collection;

/**
 * Annulation d'inscriptions (REGLES_METIER §7.3) : la ligne est conservée en CANCELLED, la place est libérée.
 * À appeler dans une transaction, après les verrous de compétition, de série et de compétiteur ;
 * les lignes d'inscription sont verrouillées en dernier, par id croissant.
 */
class RegistrationCancellation
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** Annule une inscription déjà verrouillée et confirmée. */
    public function cancel(Registration $registration, User $actor, RegistrationCancellationReason $reason, ?string $comment = null, ?string $description = null, bool $audit = true, bool $automatic = false): void
    {
        $registration->loadMissing('series', 'user');

        $registration->status = RegistrationStatus::Cancelled;
        $registration->cancelled_by = $actor->id;
        $registration->cancelled_at = now();
        $registration->cancellation_reason = $reason->value;
        $registration->cancellation_comment = $comment !== null && trim($comment) !== '' ? trim($comment) : null;
        $registration->save();

        if (! $audit) {
            return;
        }

        $this->audit->record(
            $actor, 'REGISTRATION_CANCELLED', 'registration', $registration->uuid,
            $description ?? 'Annulation d\'une inscription.',
            ['status' => RegistrationStatus::Confirmed->value],
            array_filter([
                'status' => RegistrationStatus::Cancelled->value,
                'reason' => $reason->value,
                'competitor_id' => $registration->user->uuid,
                'series_id' => $registration->series->uuid,
                'cancelled_by' => $actor->uuid,
                'comment' => $registration->cancellation_comment,
                'automatic' => $automatic ?: null,
            ], fn ($v) => $v !== null),
            $registration->user,
        );
    }

    /**
     * Annule les inscriptions confirmées d'une série (série ou compétition annulée).
     *
     * @return Collection<int, Registration>
     */
    public function cancelConfirmedOfSeries(Series $series, User $actor, RegistrationCancellationReason $reason, string $description): Collection
    {
        $registrations = Registration::query()
            ->where('series_id', $series->id)
            ->where('status', RegistrationStatus::Confirmed->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($registrations as $registration) {
            $this->cancel($registration, $actor, $reason, null, $description, automatic: true);
        }

        return $registrations;
    }
}
