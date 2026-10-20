<?php

namespace App\DTOs;

use LogicException;

final readonly class VerifiedBtnInboundMerchant
{
    private function __construct(
        public string $merchantOwnerType,
        public string $merchantOwnerKey,
        public string $partnerServiceId,
    ) {}

    /** @param array{merchantOwnerType?: string, merchantOwnerKey?: string, partnerServiceId?: string} $fields */
    public static function fromTestFixture(array $fields): self
    {
        if (! app()->environment('testing')) {
            throw new LogicException('Synthetic BTN merchant identity is available only in the test environment.');
        }

        return new self(
            $fields['merchantOwnerType'] ?? '',
            $fields['merchantOwnerKey'] ?? '',
            $fields['partnerServiceId'] ?? '',
        );
    }
}
