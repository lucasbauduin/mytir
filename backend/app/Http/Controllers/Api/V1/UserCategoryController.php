<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AgeCategoryResultResource;
use App\Models\SportSeason;
use App\Models\User;
use App\Services\Season\AgeCategoryCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserCategoryController extends Controller
{
    public function __invoke(Request $request, User $user, AgeCategoryCalculator $calculator): AgeCategoryResultResource
    {
        Gate::authorize('viewAny', User::class);

        $request->validate(['season' => ['sometimes', 'uuid']]);
        $season = $request->filled('season')
            ? SportSeason::query()->where('uuid', $request->input('season'))->firstOrFail()
            : null;

        return new AgeCategoryResultResource($calculator->forUser($user, $season));
    }
}
