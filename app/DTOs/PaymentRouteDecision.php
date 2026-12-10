<?php

namespace App\DTOs;

use App\Enums\BtnCredentialOwnerType;
use App\Enums\PaymentRecipientRoute;
use App\Enums\PaymentRouteStatus;
use LogicException;

final readonly class PaymentRouteDecision
{
    public function __construct(
        public PaymentRouteStatus $status,
        public ?BtnCredentialOwnerType $merchantOwnerType,
        public ?string $merchantOwnerTenantId,
        public ?string $merchantOwnerKey,
        public ?PaymentRecipientRoute $recipientRoute,
        public ?string $currentAccountNo,
        public ?int $recipientDestinationVersion = null,
        public ?string $reasonCode = null,
    ) {}

    public function allowsCheckout(): bool
    {
        return $this->status === PaymentRouteStatus::Allowed;
    }

    /** @return array{currentAccountNo: string} */
    public function additionalInfo(): array
    {
        if (! $this->allowsCheckout() || $this->currentAccountNo === null) {
            throw new LogicException('A denied route cannot be serialized as BTN additionalInfo.');
        }

        return ['currentAccountNo' => $this->currentAccountNo];
    }
}
