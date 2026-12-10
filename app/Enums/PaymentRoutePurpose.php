<?php

namespace App\Enums;

enum PaymentRoutePurpose: string
{
    case StudentInvoice = 'student_invoice';
    case TenantSubscription = 'tenant_subscription';
}
