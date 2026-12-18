<?php

namespace App\Actions\Registration;

use App\Contracts\RegistrationResultInspector;
use App\Enums\AttendanceStatus;
use App\Enums\CompetitionStatus;
use App\Enums\RegistrationStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

/** Saisie de la présence d'une inscription par la gestion sportive, REGLES_METIER §8.1 et §16. */
class RecordAttendance
{
    public function __construct(private readonly AuditTrail $audit, private readonly RegistrationResultInspector $results) {}

    /**
     * Ordre de verrouillage stable : compétition, série, inscription. Les contrôles sont lus après l'obtention
     * des verrous. Une valeur identique est un no-op sans audit.
     *
     * @throws DomainRuleException
     */
    public function __invoke(User $actor, Registration $target, AttendanceStatus $value): Registration
    {
        $competitionId = $target->series->competitionDiscipline->competition_id;

        return DB::transaction(function () use ($actor, $target, $value, $competitionId) {
            $competition = Competition::query()->whereKey($competitionId)->lockForUpdate()->firstOrFail();
            $series = Series::query()->whereKey($target->series_id)->lockForUpdate()->firstOrFail();
            $registration = Registration::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($competition->status === CompetitionStatus::Cancelled) {
                throw new DomainRuleException('Cette compétition est annulée.', 'ATTENDANCE_COMPETITION_CANCELLED');
            }
            if ($competition->status === CompetitionStatus::Finished) {
                throw new DomainRuleException('Cette compétition est terminée : les présences sont figées.', 'ATTENDANCE_COMPETITION_FINISHED');
            }
            if ($series->is_cancelled) {
                throw new DomainRuleException('Cette série est annulée.', 'ATTENDANCE_SERIES_CANCELLED');
            }
            if ($registration->status !== RegistrationStatus::Confirmed) {
                throw new DomainRuleException('Cette inscription est annulée.', 'ATTENDANCE_REGISTRATION_CANCELLED');
            }
            if ($competition->status !== CompetitionStatus::RegistrationsClosed) {
                throw new DomainRuleException('La présence se saisit une fois les inscriptions closes.', 'ATTENDANCE_NOT_OPEN');
            }

            $old = $registration->attendance_status;
            if ($old === $value) {
                return $registration;
            }
            if ($old === AttendanceStatus::Present && $this->results->hasResult($registration)) {
                throw new DomainRuleException('Un résultat existe pour cette inscription : la présence ne peut plus quitter PRESENT.', 'ATTENDANCE_RESULT_EXISTS');
            }

            $registration->attendance_status = $value;
            $registration->save();

            $this->audit->record(
                $actor, 'ATTENDANCE_UPDATED', 'registration', $registration->uuid,
                'Modification de la présence d\'une inscription.',
                ['attendance_status' => $old->value],
                ['attendance_status' => $value->value, 'series_id' => $series->uuid, 'competition_id' => $competition->uuid],
            );

            return $registration;
        });
    }
}
