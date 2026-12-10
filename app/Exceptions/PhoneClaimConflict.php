<?php

namespace App\Exceptions;

use DomainException;

class PhoneClaimConflict extends DomainException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('The phone number cannot be claimed under the current identity state.');
    }
}
