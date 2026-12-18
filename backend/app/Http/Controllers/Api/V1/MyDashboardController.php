<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CompetitorDashboardResource;
use App\Services\Dashboard\CompetitorDashboard;
use Illuminate\Http\Request;

/** Tableau de bord personnel : tout compte actif, uniquement ses propres données. */
class MyDashboardController extends Controller
{
    public function __invoke(Request $request, CompetitorDashboard $dashboard): CompetitorDashboardResource
    {
        return new CompetitorDashboardResource($dashboard->forUser($request->user()));
    }
}
