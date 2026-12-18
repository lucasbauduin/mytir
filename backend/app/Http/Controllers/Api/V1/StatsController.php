<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stats\StatsRequest;
use App\Http\Resources\StatsResource;
use App\Models\SportSeason;
use App\Services\Season\SeasonResolver;
use App\Services\Stats\ManagementStats;
use Illuminate\Support\Carbon;

class StatsController extends Controller
{
    public function __invoke(StatsRequest $request, ManagementStats $stats, SeasonResolver $resolver): StatsResource
    {
        $season = $request->filled('season')
            ? SportSeason::query()->where('uuid', $request->string('season')->toString())->firstOrFail()
            : $resolver->forDate(Carbon::now('Europe/Paris'));

        return new StatsResource($stats->forSeason($season));
    }
}
