<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final class BtnSnapTimestamp
{
    public function now(): string
    {
        return CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
    }
}
