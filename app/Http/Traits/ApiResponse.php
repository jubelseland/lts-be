<?php

namespace App\Http\Traits;

use App\Support\ApiMediaUrl;
use Illuminate\Http\JsonResponse;

trait ApiResponse
{
    protected function success(
        mixed $data = null,
        string $message = 'Berhasil',
        int $status = 200,
        mixed $meta = null,
        mixed $links = null,
    ): JsonResponse {
        $data = ApiMediaUrl::transform($data);

        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => $meta,
        ];

        if ($links !== null) {
            $payload['links'] = $links;
        }

        return response()->json($payload, $status);
    }

    /**
     * @param  array<string, mixed>|null  $errors
     */
    protected function error(
        string $message,
        string $errorCode,
        int $status = 400,
        ?array $errors = null,
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'message' => $message,
            'error_code' => $errorCode,
            'errors' => $errors,
        ], $status);
    }
}
