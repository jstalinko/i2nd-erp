<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthCheckController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $databaseOk = false;

        try {
            DB::select('SELECT 1');
            $databaseOk = true;
        } catch (Throwable) {
            $databaseOk = false;
        }

        $healthy = $databaseOk;

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => [
                'database' => $databaseOk ? 'ok' : 'error',
            ],
            'timestamp_utc' => now('UTC')->toIso8601String(),
        ], $healthy ? 200 : 503);
    }
}
