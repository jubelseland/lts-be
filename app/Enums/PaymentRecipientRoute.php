<?php

namespace App\Enums;

enum PaymentRecipientRoute: string
{
    case BankDefault = 'bank_default';
    case TenantGiro = 'tenant_giro';
}
