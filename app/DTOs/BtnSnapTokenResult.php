<?php

namespace App\DTOs;

final readonly class BtnSnapTokenResult
{
    public function __construct(
        private string $accessToken,
        public string $tokenType,
        public int $expiresIn,
        public ?string $responseCode,
        public ?string $responseMessage,
        public int $httpStatus,
    ) {}

    public function authorizationHeader(): string
    {
        return $this->tokenType . ' ' . $this->accessToken;
    }

    /**
     * @return array{http_status: int, response_code: ?string, response_message: ?string, token_type: string, expires_in: int}
     */
    public function safeSummary(): array
    {
        return [
            'http_status' => $this->httpStatus,
            'response_code' => $this->responseCode,
            'response_message' => $this->responseMessage,
            'token_type' => $this->tokenType,
            'expires_in' => $this->expiresIn,
        ];
    }

    public function __debugInfo(): array
    {
        return $this->safeSummary();
    }
}
