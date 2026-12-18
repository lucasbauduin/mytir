<?php

namespace App\Http\Resources;

use App\Models\Registration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Le commentaire d'annulation (réservé à la gestion sportive) est exposé avec le lot B.
 *
 * @mixin Registration
 */
class RegistrationResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $series = $this->series;
        $link = $series->competitionDiscipline;
        $manager = $request->user()?->isSportsManagement() ?? false;

        return [
            'id' => $this->uuid,
            'status' => $this->status->value,
            'attendance_status' => $this->attendance_status->value,
            'created_at' => $this->created_at->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'series' => [
                'id' => $series->uuid,
                'date' => $series->date->toDateString(),
                'start_time' => $series->startTime(),
                'end_time' => $series->endTime(),
                'is_cancelled' => $series->is_cancelled,
                'discipline' => ['id' => $link->discipline->uuid, 'name' => $link->discipline->name],
                'competition' => ['id' => $link->competition->uuid, 'name' => $link->competition->name],
            ],
            $this->mergeWhen($manager, fn () => [
                'competitor' => ['id' => $this->user->uuid, 'first_name' => $this->user->first_name, 'last_name' => $this->user->last_name],
                'created_by' => $this->creator->uuid,
            ]),
        ];
    }
}
