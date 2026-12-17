<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

final class ApiResponse
{
    /**
     * Build a standardized Public API success JSON response.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $headers
     */
    public static function success(
        mixed $data = null,
        string $message = 'Request successful',
        array $meta = [],
        int $status = 200,
        array $headers = [],
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => $meta === [] ? (object) [] : $meta,
        ], $status, $headers);
    }

    /**
     * Build a standardized paginated Public API success JSON response.
     *
     * @param  array<string, mixed>  $extraMeta
     * @param  array<string, string>  $headers
     */
    public static function paginated(
        LengthAwarePaginator $paginator,
        mixed $data,
        string $message = 'Request successful',
        array $extraMeta = [],
        int $status = 200,
        array $headers = [],
    ): JsonResponse {
        return self::success(
            data: $data,
            message: $message,
            meta: array_merge([
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ], $extraMeta),
            status: $status,
            headers: $headers,
        );
    }

    /**
     * Build a standardized Public API error JSON response.
     *
     * @param  array<string, mixed>  $errors
     * @param  array<string, string>  $headers
     */
    public static function error(
        string $message,
        int $status = 400,
        array $errors = [],
        array $headers = [],
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => $errors === [] ? (object) [] : $errors,
            'data' => null,
        ], $status, $headers);
    }
}
