<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\HealthCheckService;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __invoke(HealthCheckService $health): JsonResponse
    {
        $databaseUp = $health->databaseIsReachable();

        return response()->json([
            'status' => $databaseUp ? 'ok' : 'degraded',
            'database' => $databaseUp ? 'up' : 'down',
        ], $databaseUp ? 200 : 503);
    }
}
