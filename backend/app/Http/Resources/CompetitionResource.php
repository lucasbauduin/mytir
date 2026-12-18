<?php

namespace App\Http\Resources;

use App\Contracts\CompetitionHistoryInspector;
use App\Contracts\CompetitionRegistrationInspector;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\Series;
use App\Services\Competition\CompetitionEditRules;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Competition */
class CompetitionResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $manager = $request->user()?->isSportsManagement() ?? false;
        $rules = app(CompetitionEditRules::class);

        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'description' => $this->description,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'status' => $this->status->value,
            'season' => ['id' => $this->season->uuid, 'name' => $this->season->name, 'is_active' => $this->season->is_active],
            'shooting_range' => new ShootingRangeResource($this->shootingRange),
            'disciplines' => DisciplineResource::collection($this->disciplines)->resolve($request),
            $this->mergeWhen($manager, fn () => [
                'archived_at' => $this->archived_at?->toIso8601String(),
                'created_by' => $this->creator->uuid,
                'created_at' => $this->created_at->toIso8601String(),
                'updated_at' => $this->updated_at->toIso8601String(),
                'can_edit' => $rules->canEditDescriptive($this->resource),
                'can_edit_planning' => $rules->canEditPlanning($this->resource),
                'allowed_transitions' => array_map(fn ($status) => $status->value, $this->status->allowedTargets()),
                'can_archive' => $this->status->isFinal() && $this->archived_at === null,
                'can_unarchive' => $this->archived_at !== null,
                'can_delete' => $this->status === CompetitionStatus::Draft
                    && ! app(CompetitionRegistrationInspector::class)->hasRegistrations($this->resource)
                    && ! app(CompetitionHistoryInspector::class)->hasHistory($this->resource)
                    && ! Series::query()->whereHas('competitionDiscipline', fn ($q) => $q->where('competition_id', $this->id))->exists(),
            ]),
        ];
    }
}
