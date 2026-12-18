<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Registration\RecordAttendance;
use App\Enums\AttendanceStatus;
use App\Enums\CompetitionStatus;
use App\Enums\RegistrationStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\RecordAttendanceRequest;
use App\Models\Registration;
use App\Models\Series;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/** Participants, présence et feuille d'émargement d'une série (gestion sportive, REGLES_METIER §8.1 et §12). */
class AttendanceController extends Controller
{
    public function participants(Series $series): JsonResponse
    {
        $series->load('competitionDiscipline.competition');

        return response()->json([
            'data' => $this->confirmed($series)->map(fn (Registration $r) => [
                'registration_id' => $r->uuid,
                'competitor' => $this->competitor($r),
                'attendance_status' => $r->attendance_status->value,
                'result' => $r->result ? ['score' => $r->result->score, 'updated_at' => $r->result->updated_at->toIso8601String()] : null,
            ])->values(),
            'meta' => [
                'attendance_open' => ! $series->is_cancelled && $series->competitionDiscipline->competition->status === CompetitionStatus::RegistrationsClosed,
                'result_open' => ! $series->is_cancelled && $series->competitionDiscipline->competition->status === CompetitionStatus::RegistrationsClosed,
            ],
        ]);
    }

    public function update(RecordAttendanceRequest $request, Registration $registration, RecordAttendance $record): JsonResponse
    {
        $registration->load('series.competitionDiscipline');
        $updated = $record($request->user(), $registration, AttendanceStatus::from($request->input('attendance_status')));

        return response()->json(['data' => ['registration_id' => $updated->uuid, 'attendance_status' => $updated->attendance_status->value]]);
    }

    /** @throws DomainRuleException */
    public function sheet(Series $series): JsonResponse
    {
        $series->load('competitionDiscipline.competition', 'competitionDiscipline.discipline');
        $competition = $series->competitionDiscipline->competition;

        if ($series->is_cancelled) {
            throw new DomainRuleException('Cette série est annulée.', 'ATTENDANCE_SHEET_NOT_AVAILABLE');
        }
        if (! in_array($competition->status, [CompetitionStatus::RegistrationsClosed, CompetitionStatus::Finished], true)) {
            throw new DomainRuleException('La feuille d\'émargement est disponible une fois les inscriptions closes.', 'ATTENDANCE_SHEET_NOT_AVAILABLE');
        }

        return response()->json(['data' => [
            'competition' => ['id' => $competition->uuid, 'name' => $competition->name],
            'discipline' => ['id' => $series->competitionDiscipline->discipline->uuid, 'name' => $series->competitionDiscipline->discipline->name],
            'series' => ['id' => $series->uuid, 'date' => $series->date->toDateString(), 'start_time' => $series->startTime(), 'end_time' => $series->endTime()],
            'participants' => $this->confirmed($series)->map(fn (Registration $r) => [
                'last_name' => $r->user->last_name, 'first_name' => $r->user->first_name, 'license_number' => $r->user->license_number,
            ])->values(),
        ]]);
    }

    /** @return Collection<int, Registration> */
    private function confirmed(Series $series)
    {
        return Registration::query()->with('user', 'result')
            ->where('registrations.series_id', $series->id)
            ->where('registrations.status', RegistrationStatus::Confirmed->value)
            ->join('users', 'users.id', '=', 'registrations.user_id')
            ->select('registrations.*')
            ->orderBy('users.last_name')->orderBy('users.first_name')->orderBy('registrations.id')
            ->get();
    }

    /** @return array<string, mixed> */
    private function competitor(Registration $r): array
    {
        return ['id' => $r->user->uuid, 'first_name' => $r->user->first_name, 'last_name' => $r->user->last_name, 'license_number' => $r->user->license_number];
    }
}
