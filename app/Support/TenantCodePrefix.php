<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\Str;

final class TenantCodePrefix
{
    public function forTenant(?string $tenantId): string
    {
        $tenantName = $tenantId === null
            ? null
            : Tenant::query()->whereKey($tenantId)->value('name');

        return $this->fromName($tenantName);
    }

    public function fromName(?string $tenantName): string
    {
        $normalizedName = Str::upper(Str::ascii((string) $tenantName));
        preg_match('/[A-Z0-9]/', $normalizedName, $matches);

        return str_pad((string) ord($matches[0] ?? 'A'), 2, '0', STR_PAD_LEFT);
    }
}
