<?php

namespace App\Services\Reminder;

use App\Enums\RegistrationStatus;
use App\Enums\ReminderType;
use App\Enums\UserStatus;
use App\Models\Registration;
use App\Services\Notification\BusinessNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Envoie les rappels échus (REGLES_METIER §10). Sans état de planification : chaque passage recalcule les échéances
 * depuis les inscriptions courantes, de sorte qu'une annulation ou un changement de série les prend en compte.
 * Idempotent : la table `reminder_deliveries` (unique destinataire/série/type) garantit un seul envoi.
 */
class ReminderDispatcher
{
    public function __construct(
        private readonly ReminderSchedule $schedule,
        private readonly ReminderEligibility $eligibility,
        private readonly BusinessNotifier $notifier,
    ) {}

    /** @return int nombre de rappels créés */
    public function dispatchDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $tolerance = max(0, (int) config('reminders.catch_up_hours'));
        $today = $now->setTimezone(config('app.timezone'))->startOfDay();
        $sent = 0;

        // Le rappel le plus lointain (7 jours) plus la tolérance borne les séries à examiner.
        $horizon = $today->addDays(8 + intdiv($tolerance, 24));

        Registration::query()
            ->where('status', RegistrationStatus::Confirmed)
            ->whereHas('user', fn ($q) => $q->where('status', UserStatus::Active))
            ->whereHas('series', fn ($q) => $q->where('is_cancelled', false)
                ->whereDate('date', '>=', $today->format('Y-m-d'))->whereDate('date', '<=', $horizon->format('Y-m-d'))
                ->whereHas('competitionDiscipline.competition', fn ($c) => $c->whereIn('status', array_map(fn ($s) => $s->value, ReminderEligibility::COMPETITION_STATUSES))))
            ->with('user', 'series.competitionDiscipline.competition', 'series.competitionDiscipline.discipline')
            ->orderBy('id')
            ->chunkById(200, function ($registrations) use ($now, $tolerance, &$sent) {
                foreach ($registrations as $registration) {
                    foreach (ReminderType::cases() as $type) {
                        if ($this->isDue($registration, $type, $now, $tolerance) && $this->send($registration, $type)) {
                            $sent++;
                        }
                    }
                }
            });

        return $sent;
    }

    private function isDue(Registration $registration, ReminderType $type, CarbonImmutable $now, int $tolerance): bool
    {
        $due = $this->schedule->dueAt($registration->series, $type);

        return $due->lessThanOrEqualTo($now)
            && $now->lessThan($due->addHours($tolerance))
            && $now->lessThan($this->schedule->startsAt($registration->series))
            // Pas de rappel rétroactif : l'échéance doit suivre la création de l'inscription.
            && $due->greaterThanOrEqualTo($registration->created_at);
    }

    private function send(Registration $registration, ReminderType $type): bool
    {
        try {
            return DB::transaction(function () use ($registration, $type) {
                // Verrou et relecture : une annulation concurrente prime sur le rappel.
                $locked = Registration::query()->whereKey($registration->id)->lockForUpdate()->first();
                if ($locked === null || ! $this->eligibility->isEligible($locked)) {
                    return false;
                }
                $created = DB::table('reminder_deliveries')->insertOrIgnore([
                    'user_id' => $locked->user_id,
                    'series_id' => $locked->series_id,
                    'registration_id' => $locked->id,
                    'type' => $type->value,
                    'due_at' => $this->schedule->dueAt($locked->series, $type)->utc(),
                    'created_at' => now(),
                ]);
                if ($created === 0) {
                    return false;
                }
                $this->notifier->reminder($locked, $type);

                return true;
            });
        } catch (Throwable $e) {
            // La ligne de suivi est annulée avec la transaction : le rappel sera retenté dans la fenêtre de tolérance.
            report(new \RuntimeException('Rappel impossible : '.$e::class));

            return false;
        }
    }
}
