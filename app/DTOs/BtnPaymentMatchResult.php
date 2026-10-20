<?php

namespace App\DTOs;

use App\Models\BtnVirtualAccount;

final readonly class BtnPaymentMatchResult
{
    public function __construct(
        public ?BtnVirtualAccount $account,
        public string $reasonCode,
    ) {}

    public function isMatched(): bool
    {
        return $this->account instanceof BtnVirtualAccount;
    }
}
