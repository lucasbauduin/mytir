<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Competition\CancelSeries;
use App\Actions\Competition\CreateSeries;
use App\Actions\Competition\DeleteSeries;
use App\Actions\Competition\UpdateSeries;
use App\Http\Controllers\Controller;
use App\Http\Requests\Series\SeriesRequest;
use App\Http\Resources\SeriesResource;
use App\Models\Competition;
use App\Models\Series;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SeriesController extends Controller
{
    private const RELATIONS = ['competitionDiscipline.competition', 'competitionDiscipline.discipline', 'creator'];

    public function index(Competition $competition): AnonymousResourceCollection
    {
        abort_unless(Gate::allows('view', $competition), 404);

        $series = Series::query()->with(self::RELATIONS)
            ->whereHas('competitionDiscipline', fn ($q) => $q->where('competition_id', $competition->id))
            ->orderBy('date')->orderBy('start_time')->orderBy('id')
            ->get();

        return SeriesResource::collection($series);
    }

    public function show(Series $series): SeriesResource
    {
        abort_unless(Gate::allows('view', $series->load(self::RELATIONS)), 404);

        return new SeriesResource($series);
    }

    public function store(SeriesRequest $request, Competition $competition, CreateSeries $create): JsonResponse
    {
        $series = $create($request->user(), $competition, $request->validated())->load(self::RELATIONS);

        return (new SeriesResource($series))->response()->setStatusCode(201);
    }

    public function update(SeriesRequest $request, Series $series, UpdateSeries $update): SeriesResource
    {
        return new SeriesResource($update($request->user(), $series, $request->validated())->load(self::RELATIONS));
    }

    public function cancel(Request $request, Series $series, CancelSeries $cancel): SeriesResource
    {
        Gate::authorize('cancel', $series);

        return new SeriesResource($cancel($request->user(), $series)->load(self::RELATIONS));
    }

    public function destroy(Request $request, Series $series, DeleteSeries $delete): Response
    {
        Gate::authorize('delete', $series);
        $delete($request->user(), $series);

        return response()->noContent();
    }
}
