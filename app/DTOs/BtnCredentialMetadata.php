<?php

namespace App\DTOs;

use App\Enums\BtnCredentialOwnerType;
use App\Enums\DeploymentMode;

final readonly class BtnCredentialMetadata
{
    public function __construct(
        public BtnCredentialOwnerType $ownerType,
        public ?string $tenantId,
        public string $ownerKey,
    ) {}

    public static function forMode(DeploymentMode $mode): self
    {
        return match ($mode) {
            DeploymentMode::DedicatedTenant => new self(BtnCredentialOwnerType::DedicatedMerchant, null, 'BINNA_BANUA'),
            DeploymentMode::SaaSMultiTenant => new self(BtnCredentialOwnerType::Platform, null, 'JUBELSE'),
        };
    }
}
