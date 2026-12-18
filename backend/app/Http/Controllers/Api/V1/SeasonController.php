<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Season\CreateSeason;
use App\Actions\Season\UpdateSeason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Season\ResolveSeasonRequest;
use App\Http\Requests\Season\SeasonRequest;
use App\Http\Resources\SportSeasonResource;
use App\Models\SportSeason;
use App\Services\Season\SeasonResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class SeasonController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', SportSeason::class);

        return SportSeasonResource::collection(SportSeason::query()->orderByDesc('start_date')->orderBy('id')->paginate(
            min(max((int) $request->input('per_page', 50), 1), 100),
        )->withQueryString());
    }

    public function show(SportSeason $season): SportSeasonResource
    {
        Gate::authorize('view', $season);

        return new SportSeasonResource($season);
    }

    public function store(SeasonRequest $request, CreateSeason $create): JsonResponse
    {
        return (new SportSeasonResource($create($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function update(SeasonRequest $request, SportSeason $season, UpdateSeason $update): SportSeasonResource
    {
        return new SportSeasonResource($update($request->user(), $season, $request->validated()));
    }

    public function resolve(ResolveSeasonRequest $request, SeasonResolver $resolver): SportSeasonResource
    {
        return new SportSeasonResource($resolver->forPeriod(
            Carbon::parse($request->input('start_date')),
            Carbon::parse($request->input('end_date')),
        ));
    }
}
