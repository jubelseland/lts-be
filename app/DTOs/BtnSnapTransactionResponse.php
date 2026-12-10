<?php

namespace App\DTOs;

final readonly class BtnSnapTransactionResponse
{
    /**
     * @param  array<string, mixed>|null  $payload
     * @param  list<string>  $externalIds
     */
    public function __construct(
        public ?int $httpStatus,
        public ?string $responseCode,
        public ?string $responseMessage,
        public ?array $payload,
        public bool $transportUnknown = false,
        public array $externalIds = [],
    ) {}

    public function __debugInfo(): array
    {
        return [
            'http_status' => $this->httpStatus,
            'response_code' => $this->responseCode,
            'response_message' => $this->responseMessage,
            'payload' => '[omitted]',
            'transport_unknown' => $this->transportUnknown,
            'external_ids' => $this->externalIds,
        ];
    }
}
