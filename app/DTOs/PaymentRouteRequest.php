<?php

namespace App\DTOs;

use App\Enums\PaymentRoutePurpose;
use App\Models\FinanceBill;
use App\Models\Student;
use App\Models\Tenant;

final readonly class PaymentRouteRequest
{
    private function __construct(
        public PaymentRoutePurpose $purpose,
        public Student | Tenant $payer,
        public string $invoiceTenantId,
        public ?FinanceBill $studentBill,
        public ?string $originatingTenantId,
    ) {}

    public static function forStudentBill(FinanceBill $bill, Student $student, string $originatingTenantId): self
    {
        return new self(PaymentRoutePurpose::StudentInvoice, $student, (string) $bill->tenant_id, $bill, $originatingTenantId);
    }

    public static function forTenantSubscription(Tenant $tenant): self
    {
        return new self(PaymentRoutePurpose::TenantSubscription, $tenant, (string) $tenant->getKey(), null, (string) $tenant->getKey());
    }
}
