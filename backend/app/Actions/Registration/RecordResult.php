<?php

namespace App\Actions\Registration;

use App\Enums\AttendanceStatus;
use App\Enums\CompetitionStatus;
use App\Enums\RegistrationStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\Result;
use App\Models\Series;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

/** Saisie et correction du score d'une inscription par la gestion sportive, REGLES_METIER §8.2 et §16. */
class RecordResult
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * Ordre de verrouillage stable : compétition, série, inscription (identique à RecordAttendance).
     * Les contrôles sont lus après l'obtention des verrous. Une valeur identique est un no-op sans audit.
     *
     * @throws DomainRuleException
     */
    public function __invoke(User $actor, Registration $target, string $score): Result
    {
        $competitionId = $target->series->competitionDiscipline->competition_id;
        $score = number_format((float) $score, 2, '.', '');

        return DB::transaction(function () use ($actor, $target, $score, $competitionId) {
            $competition = Competition::query()->whereKey($competitionId)->lockForUpdate()->firstOrFail();
            $series = Series::query()->whereKey($target->series_id)->lockForUpdate()->firstOrFail();
            $registration = Registration::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($competition->status === CompetitionStatus::Cancelled) {
                throw new DomainRuleException('Cette compétition est annulée.', 'RESULT_COMPETITION_CANCELLED');
            }
            if ($competition->status === CompetitionStatus::Finished) {
                throw new DomainRuleException('Cette compétition est terminée : les résultats sont figés.', 'RESULT_COMPETITION_FINISHED');
            }
            if ($series->is_cancelled) {
                throw new DomainRuleException('Cette série est annulée.', 'RESULT_SERIES_CANCELLED');
            }
            if ($registration->status !== RegistrationStatus::Confirmed) {
                throw new DomainRuleException('Cette inscription est annulée.', 'RESULT_REGISTRATION_CANCELLED');
            }
            if ($competition->status !== CompetitionStatus::RegistrationsClosed) {
                throw new DomainRuleException('Le résultat se saisit une fois les inscriptions closes.', 'RESULT_NOT_OPEN');
            }
            if ($registration->attendance_status !== AttendanceStatus::Present) {
                throw new DomainRuleException('Un résultat n\'est possible que pour un compétiteur présent.', 'RESULT_ATTENDANCE_NOT_PRESENT');
            }

            $context = ['registration_id' => $registration->uuid, 'series_id' => $series->uuid, 'competition_id' => $competition->uuid];
            $result = Result::query()->where('registration_id', $registration->id)->first();

            if ($result === null) {
                $result = Result::create(['registration_id' => $registration->id, 'score' => $score, 'created_by' => $actor->id]);
                $this->audit->record($actor, 'RESULT_RECORDED', 'result', $result->uuid, 'Saisie du résultat d\'une inscription.', null, ['score' => $score, ...$context], $registration->user);

                return $result->refresh();
            }

            $old = number_format((float) $result->score, 2, '.', '');
            if ($old === $score) {
                return $result;
            }

            $result->score = $score;
            $result->save();
            $this->audit->record($actor, 'RESULT_CORRECTED', 'result', $result->uuid, 'Correction du résultat d\'une inscription.', ['score' => $old], ['score' => $score, ...$context], $registration->user);

            return $result->refresh();
        });
    }
}
