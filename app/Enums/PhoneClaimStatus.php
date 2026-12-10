<?php

namespace App\Enums;

enum PhoneClaimStatus: string
{
    case Active = 'active';
    case Reserved = 'reserved';
    case Released = 'released';
}
