<?php

namespace App\Enums;

enum BtnCredentialOwnerType: string
{
    case Platform = 'platform';
    case Tenant = 'tenant';
    case DedicatedMerchant = 'dedicated_merchant';
    case Unconfigured = 'unconfigured';
}
