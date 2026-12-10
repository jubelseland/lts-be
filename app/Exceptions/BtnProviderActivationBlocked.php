<?php

namespace App\Exceptions;

use RuntimeException;

class BtnProviderActivationBlocked extends RuntimeException
{
    /** @param array<int, string> $blockers */
    public function __construct(public readonly array $blockers)
    {
        parent::__construct(implode(' ', $blockers));
    }
}
