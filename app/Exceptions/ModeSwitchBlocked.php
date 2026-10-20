<?php

namespace App\Exceptions;

use RuntimeException;

class ModeSwitchBlocked extends RuntimeException
{
    /**
     * @param  array<int, string>  $blockers
     */
    public function __construct(public readonly array $blockers)
    {
        parent::__construct('Perpindahan mode ditolak oleh preflight.');
    }
}
