<?php

namespace App\Http\Resources;

use App\Models\Registration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Liste blanche : aucun identifiant interne, aucune identité de gestionnaire (même pour un gestionnaire consultant
 * son propre tableau de bord). Construite à partir du tableau produit par CompetitorDashboard.
 */
class CompetitorDashboardResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = $this->resource;

        return [
            'next_competitions' => $data['next_competitions']->map(fn (array $row) => [
                'id' => $row['competition']->uuid,
                'name' => $row['competition']->name,
                'status' => $row['competition']->status->value,
                'series_count' => $row['series_count'],
                'next_series' => $this->series($row['first']),
            ])->all(),
            'registrations' => $data['registrations']->map(fn (Registration $r) => ['id' => $r->uuid, 'series' => $this->series($r)])->all(),
            'registrations_count' => $data['registrations_count'],
            'recent_results' => $data['recent_results']->map(fn (Registration $r) => [
                'score' => $r->result->score,
                'updated_at' => $r->result->updated_at->toIso8601String(),
                'series' => $this->series($r),
            ])->all(),
            'category' => (new AgeCategoryResultResource($data['category']))->toArray($request),
            'upcoming_reminders' => $data['upcoming_reminders']->map(fn (array $row) => [
                'type' => $row['type']->value,
                'due_at' => $row['due_at']->toIso8601String(),
                'series' => $this->series($row['registration']),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function series(Registration $registration): array
    {
        $series = $registration->series;
        $link = $series->competitionDiscipline;

        return [
            'date' => $series->date->toDateString(),
            'start_time' => $series->startTime(),
            'end_time' => $series->endTime(),
            'is_cancelled' => $series->is_cancelled,
            'discipline' => ['name' => $link->discipline->name],
            'competition' => ['id' => $link->competition->uuid, 'name' => $link->competition->name, 'status' => $link->competition->status->value],
        ];
    }
}
