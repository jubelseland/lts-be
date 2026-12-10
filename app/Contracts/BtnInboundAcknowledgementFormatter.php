<?php

namespace App\Contracts;

use App\Enums\BtnPaymentEventProcessingStatus;

interface BtnInboundAcknowledgementFormatter
{
    /** @return array<string, mixed> */
    public function format(BtnPaymentEventProcessingStatus $status, ?string $reasonCode = null): array;
}
