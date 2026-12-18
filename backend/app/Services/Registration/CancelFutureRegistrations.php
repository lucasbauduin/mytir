<?php

namespace App\Services\Registration;

use App\Contracts\CompetitorDeactivationHandler;
use App\Enums\CompetitionStatus;
use App\Enums\RegistrationCancellationReason;
use App\Enums\RegistrationStatus;
use App\Models\Registration;
use App\Models\User;
use App\Services\Notification\BusinessNotifier;

/**
 * Désactivation d'un compétiteur : annule ses inscriptions futures encore confirmées (REGLES_METIER §1.4).
 * Est « future » une inscription confirmée dont la série n'est pas annulée, dans une compétition ni terminée ni annulée,
 * et dont le début est postérieur à l'instant courant. Appelé dans la transaction, le compétiteur étant verrouillé.
 */
class CancelFutureRegistrations implements CompetitorDeactivationHandler
{
    public function __construct(private readonly RegistrationCancellation $cancellation, private readonly BusinessNotifier $notifier) {}

    public function handle(User $competitor, User $actor): void
    {
        $now = now();

        $registrations = Registration::query()
            ->where('user_id', $competitor->id)
            ->where('status', RegistrationStatus::Confirmed->value)
            ->whereHas('series', fn ($q) => $q->where('is_cancelled', false)
                ->whereRaw('TIMESTAMP(series.date, series.start_time) > ?', [$now->format('Y-m-d H:i:s')])
                ->whereHas('competitionDiscipline.competition', fn ($c) => $c->whereNotIn('status', [CompetitionStatus::Finished->value, CompetitionStatus::Cancelled->value])))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($registrations as $registration) {
            $this->cancellation->cancel(
                $registration, $actor, RegistrationCancellationReason::ManagementRequest, null,
                'Annulation d\'une inscription future du fait de la désactivation du compétiteur.',
                automatic: true,
            );
        }

        $this->notifier->competitorDeactivated($competitor, $actor, $registrations->count());
    }
}
