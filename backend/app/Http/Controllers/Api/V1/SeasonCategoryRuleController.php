<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Season\SaveCategoryRule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Season\CategoryRuleRequest;
use App\Http\Resources\SeasonAgeCategoryResource;
use App\Models\SeasonAgeCategory;
use App\Models\SportSeason;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SeasonCategoryRuleController extends Controller
{
    /** Les règles de toutes les saisons, y compris passées, restent consultables. */
    public function index(SportSeason $season): AnonymousResourceCollection
    {
        Gate::authorize('manageRules', $season);

        return SeasonAgeCategoryResource::collection(
            $season->categoryRules()->with('category')->orderBy('sex')->orderBy('min_birth_date')->orderBy('id')->get(),
        );
    }

    public function store(CategoryRuleRequest $request, SportSeason $season, SaveCategoryRule $save): JsonResponse
    {
        $rule = $save->create($request->user(), $season, $request->validated())->load('category');

        return (new SeasonAgeCategoryResource($rule))->response()->setStatusCode(201);
    }

    public function update(CategoryRuleRequest $request, SportSeason $season, SeasonAgeCategory $rule, SaveCategoryRule $save): SeasonAgeCategoryResource
    {
        $this->belongsTo($season, $rule);

        return new SeasonAgeCategoryResource($save->update($request->user(), $season, $rule, $request->validated())->load('category'));
    }

    public function destroy(Request $request, SportSeason $season, SeasonAgeCategory $rule, SaveCategoryRule $save): Response
    {
        Gate::authorize('manageRules', $season);
        $this->belongsTo($season, $rule);
        $save->delete($request->user(), $season, $rule);

        return response()->noContent();
    }

    private function belongsTo(SportSeason $season, SeasonAgeCategory $rule): void
    {
        $rule->sport_season_id === $season->id || abort(404);
    }
}
