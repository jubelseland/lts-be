<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

final class BtnSnapExternalIdGenerator
{
    public function generate(): string
    {
        $date = now('Asia/Jakarta')->format('Ymd');

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $externalId = Str::upper(Str::random(16));
            $key = 'btn:snap:external-id:' . $date . ':' . $externalId;

            if (Cache::add($key, true, now('Asia/Jakarta')->endOfDay())) {
                return $externalId;
            }
        }

        throw new RuntimeException('Unable to reserve a unique BTN external ID.');
    }
}
