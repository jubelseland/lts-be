<?php

namespace App\Enums;

/**
 * Derived from the subscription dates on every request, never stored.
 */
enum SubscriptionState: string
{
    case Unmanaged = 'unmanaged';
    case Trial = 'trial';
    case Active = 'active';
    case Expiring = 'expiring';
    case Grace = 'grace';
    case Locked = 'locked';
}
