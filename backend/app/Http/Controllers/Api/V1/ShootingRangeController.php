<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ShootingRange\CreateShootingRange;
use App\Actions\ShootingRange\SetShootingRangeActive;
use App\Actions\ShootingRange\UpdateShootingRange;
use App\Http\Controllers\Controller;
use App\Http\Requests\Referential\ShootingRangeRequest;
use App\Http\Resources\ShootingRangeResource;
use App\Models\ShootingRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ShootingRangeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ShootingRange::class);
        $filters = $request->validate(['is_active' => ['sometimes', 'boolean']]);

        return ShootingRangeResource::collection(
            ShootingRange::query()
                ->when(array_key_exists('is_active', $filters), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
                ->orderBy('name')->orderBy('id')->get()
        );
    }

    public function store(ShootingRangeRequest $request, CreateShootingRange $create): JsonResponse
    {
        return (new ShootingRangeResource($create($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function show(ShootingRange $shootingRange): ShootingRangeResource
    {
        Gate::authorize('view', $shootingRange);

        return new ShootingRangeResource($shootingRange);
    }

    public function update(ShootingRangeRequest $request, ShootingRange $shootingRange, UpdateShootingRange $update): ShootingRangeResource
    {
        return new ShootingRangeResource($update($request->user(), $shootingRange, $request->validated()));
    }

    public function activate(Request $request, ShootingRange $shootingRange, SetShootingRangeActive $set): ShootingRangeResource
    {
        Gate::authorize('update', $shootingRange);

        return new ShootingRangeResource($set($request->user(), $shootingRange, true));
    }

    public function deactivate(Request $request, ShootingRange $shootingRange, SetShootingRangeActive $set): ShootingRangeResource
    {
        Gate::authorize('update', $shootingRange);

        return new ShootingRangeResource($set($request->user(), $shootingRange, false));
    }
}
