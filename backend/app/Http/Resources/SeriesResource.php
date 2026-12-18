<?php

namespace App\Http\Resources;

use App\Contracts\SeriesRegistrationInspector;
use App\Models\Series;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Series */
class SeriesResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $manager = $request->user()?->isSportsManagement() ?? false;
        $link = $this->competitionDiscipline;
        $editable = ! $this->is_cancelled && ! $link->competition->status->isFinal();

        return [
            'id' => $this->uuid,
            'competition_id' => $link->competition->uuid,
            'discipline' => ['id' => $link->discipline->uuid, 'name' => $link->discipline->name],
            'date' => $this->date->toDateString(),
            'start_time' => $this->startTime(),
            'end_time' => $this->endTime(),
            'capacity' => $this->capacity,
            'is_cancelled' => $this->is_cancelled,
            $this->mergeWhen($manager, fn () => [
                'created_by' => $this->creator->uuid,
                'created_at' => $this->created_at->toIso8601String(),
                'updated_at' => $this->updated_at->toIso8601String(),
                'can_edit' => $editable,
                'can_edit_schedule' => $editable && app(SeriesRegistrationInspector::class)->confirmedCount($this->resource) === 0,
                'can_cancel' => $editable,
                'can_delete' => ! $link->competition->status->isFinal() && ! app(SeriesRegistrationInspector::class)->hasHistory($this->resource),
            ]),
        ];
    }
}
