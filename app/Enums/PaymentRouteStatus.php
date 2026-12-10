<?php

namespace App\Enums;

enum PaymentRouteStatus: string
{
    case Allowed = 'allowed';
    case Denied = 'denied';
    case NotSupported = 'not_supported';
}
