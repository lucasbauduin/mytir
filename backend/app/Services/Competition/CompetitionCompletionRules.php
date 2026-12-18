<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionCompletionInspector;
use App\Enums\AttendanceStatus;
use App\Enums\RegistrationStatus;
use App\Models\Competition;
use App\Models\Registration;

/**
 * Conditions de fin de REGLES_METIER §8.3, évaluées sous le verrou de la compétition.
 * « Toutes les séries sont terminées ou annulées » reste neutre : aucun état « terminée » n'est
 * défini pour une série (point ouvert, §6.3). Les inscriptions annulées sont ignorées.
 */
class CompetitionCompletionRules implements CompetitionCompletionInspector
{
    public function unmetCondition(Competition $competition): ?string
    {
        $confirmed = fn () => Registration::query()
            ->where('registrations.status', RegistrationStatus::Confirmed->value)
            ->whereIn('registrations.series_id', $competition->competitionDisciplines()->join('series', 'series.competition_discipline_id', '=', 'competition_disciplines.id')->select('series.id'));

        if ($confirmed()->where('registrations.attendance_status', AttendanceStatus::NotRecorded->value)->exists()) {
            return 'COMPETITION_FINISH_ATTENDANCE_INCOMPLETE';
        }

        $missingResult = $confirmed()
            ->where('registrations.attendance_status', AttendanceStatus::Present->value)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('results')->whereColumn('results.registration_id', 'registrations.id'));

        return $missingResult->exists() ? 'COMPETITION_FINISH_RESULT_MISSING' : null;
    }
}
