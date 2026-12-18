<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Season\CreateAgeCategory;
use App\Actions\Season\UpdateAgeCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Season\AgeCategoryRequest;
use App\Http\Resources\AgeCategoryResource;
use App\Models\AgeCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AgeCategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', AgeCategory::class);

        return AgeCategoryResource::collection(AgeCategory::query()->orderBy('name')->orderBy('id')->get());
    }

    public function store(AgeCategoryRequest $request, CreateAgeCategory $create): JsonResponse
    {
        return (new AgeCategoryResource($create($request->user(), $request->validated('name'))))->response()->setStatusCode(201);
    }

    public function update(AgeCategoryRequest $request, AgeCategory $ageCategory, UpdateAgeCategory $update): AgeCategoryResource
    {
        return new AgeCategoryResource($update($request->user(), $ageCategory, $request->validated('name')));
    }
}
