<?php

namespace App\Http\Resources;

use App\Models\Registration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Le commentaire d'annulation et son auteur sont réservés à la gestion sportive. Le résultat n'est
 * chargé que pour le compétiteur propriétaire ou la gestion (REGLES_METIER §8.2).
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
            'result' => $this->whenLoaded('result', fn () => $this->result ? ['score' => $this->result->score, 'updated_at' => $this->result->updated_at->toIso8601String()] : null),
            'previous_registration_id' => $this->previousRegistration?->uuid,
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
                'competition' => ['id' => $link->competition->uuid, 'name' => $link->competition->name, 'status' => $link->competition->status->value],
            ],
            $this->mergeWhen($manager, fn () => [
                'competitor' => ['id' => $this->user->uuid, 'first_name' => $this->user->first_name, 'last_name' => $this->user->last_name],
                'created_by' => $this->creator->uuid,
                'cancelled_by' => $this->whenLoaded('canceller', fn () => $this->canceller ? [
                    'id' => $this->canceller->uuid, 'first_name' => $this->canceller->first_name, 'last_name' => $this->canceller->last_name,
                ] : null),
                'cancellation_comment' => $this->cancellation_comment,
            ]),
        ];
    }
}
