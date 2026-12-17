<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success(
            data: [
                'status' => 'ok',
                'service' => 'public-api',
            ],
            message: 'Service is healthy',
            meta: [
                'version' => 'v1',
                'timestamp' => now('UTC')->toIso8601String(),
            ],
        );
    }
}
