<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Totaux de la gestion sportive ; ressource construite à partir du tableau produit par ManagementStats. */
class StatsResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $stats = $this->resource;
        $season = fn ($model) => $model === null ? null : [
            'id' => $model->uuid,
            'name' => $model->name,
            'start_date' => $model->start_date->toDateString(),
            'end_date' => $model->end_date->toDateString(),
            'is_active' => $model->is_active,
        ];

        return [
            'season' => $season($stats['season']),
            'competitors' => $stats['competitors'],
            'competitions' => $stats['competitions'],
            'participations' => $stats['participations'],
            'registrations' => $stats['registrations'],
            'fill_rate' => $stats['fill_rate'],
            'seasons_activity' => array_map(fn (array $row) => [
                'season' => $season($row['season']),
                'competitions' => $row['competitions'],
                'registrations' => $row['registrations'],
                'participations' => $row['participations'],
            ], $stats['seasons_activity']),
        ];
    }
}
