<?php

namespace App\DTOs;

final readonly class BtnCustomerNoEligibilityResult
{
    public function __construct(
        public bool $eligible,
        public ?string $customerNo,
        public string $reason,
    ) {}
}
