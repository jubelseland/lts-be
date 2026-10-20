<?php

namespace App\DTOs;

final readonly class BtnPaymentReadinessResult
{
    /**
     * @param  array<int, string>  $blockers
     */
    public function __construct(
        public bool $ready,
        public bool $providerEnabled,
        public bool $merchantIdentityDerivedFromMode,
        public bool $credentialOwnershipConfirmed,
        public bool $credentialsAvailable,
        public bool $signingKeysAvailable,
        public bool $developmentHost,
        public bool $partnerPrefixEligible,
        public bool $dedicatedRoutePolicyValid,
        public bool $tenantIsolationAvailable,
        public ?int $tenantsMissingGiro,
        public array $blockers,
    ) {}
}
