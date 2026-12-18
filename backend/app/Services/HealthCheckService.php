<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

class HealthCheckService
{
    public function databaseIsReachable(): bool
    {
        try {
            DB::connection()->select('SELECT 1');

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
