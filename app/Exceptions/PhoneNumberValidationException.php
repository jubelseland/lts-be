<?php

namespace App\Exceptions;

use InvalidArgumentException;

final class PhoneNumberValidationException extends InvalidArgumentException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
