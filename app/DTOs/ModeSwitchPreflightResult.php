<?php

namespace App\DTOs;

final readonly class ModeSwitchPreflightResult
{
    /**
     * @param  array<int, string>  $blockers
     */
    public function __construct(
        public bool $allowed,
        public array $blockers,
        public int $currentVersion,
    ) {}
}
