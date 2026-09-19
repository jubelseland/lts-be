<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiException extends Exception implements ShouldntReport
{
    /**
     * @param  array<string, mixed>|null  $errors
     */
    public function __construct(
        public string $errorCode,
        string $message,
        public int $status = 400,
        public ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'error_code' => $this->errorCode,
            'errors' => $this->errors,
        ], $this->status);
    }
}
