<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Registration\RecordResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\RecordResultRequest;
use App\Models\Registration;
use Illuminate\Http\JsonResponse;

/** Saisie et correction du résultat d'une inscription (gestion sportive, REGLES_METIER §8.2). Aucune suppression. */
class ResultController extends Controller
{
    public function update(RecordResultRequest $request, Registration $registration, RecordResult $record): JsonResponse
    {
        $registration->load('series.competitionDiscipline');
        $result = $record($request->user(), $registration, (string) $request->input('score'));

        return response()->json(['data' => ['registration_id' => $registration->uuid, 'score' => $result->score, 'updated_at' => $result->updated_at->toIso8601String()]]);
    }
}
