<?php

namespace App\Http\Resources;

use App\Models\AuditLog;
use App\Models\Series;
use App\Services\Audit\PersonalHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Événement de « Mon historique » (REGLES_METIER §13) : libellés lisibles, origine sans identité du gestionnaire,
 * ni valeurs brutes, ni identifiant interne. Le contexte est fourni par la relation `historySeries`.
 *
 * @mixin AuditLog
 */
class MyHistoryResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $origin = PersonalHistory::origin($this->resource);
        /** @var Series|null $series */
        $series = $this->resource->relationLoaded('historySeries') ? $this->resource->getRelation('historySeries') : null;
        $score = in_array($this->action, ['RESULT_RECORDED', 'RESULT_CORRECTED'], true) ? ($this->new_values['score'] ?? null) : null;

        return [
            'id' => $this->uuid,
            'type' => $this->action,
            'type_label' => PersonalHistory::TYPES[$this->action] ?? $this->action,
            'occurred_at' => $this->created_at?->timezone('Europe/Paris')->toIso8601String(),
            'origin' => $origin,
            'origin_label' => PersonalHistory::ORIGINS[$origin],
            'detail' => PersonalHistory::detail($this->resource),
            'competition_name' => $series?->competitionDiscipline?->competition?->name,
            'discipline_name' => $series?->competitionDiscipline?->discipline?->name,
            'series_date' => $series?->date?->toDateString(),
            'series_start_time' => $series !== null ? substr((string) $series->start_time, 0, 5) : null,
            'series_end_time' => $series !== null ? substr((string) $series->end_time, 0, 5) : null,
            'score' => $score !== null ? (string) $score : null,
        ];
    }
}
