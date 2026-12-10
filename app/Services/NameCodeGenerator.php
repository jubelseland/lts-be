<?php

namespace App\Services;

use App\Support\TenantCodePrefix;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class NameCodeGenerator
{
    public function __construct(private TenantCodePrefix $tenantCodePrefix) {}

    /**
     * Generate a tenant-scoped, name-based identifier with a two-digit tenant prefix and four random digits.
     *
     * @param  class-string<Model>  $modelClass
     */
    public function generate(
        string $modelClass,
        ?string $name,
        ?string $tenantId,
        string $column,
        int $maxLength,
    ): string {
        $prefix = Str::slug(trim((string) $name), '_');
        $prefix = $prefix !== '' ? $prefix : 'item';
        $prefix = Str::substr($prefix, 0, max(1, $maxLength - 7));
        $tenantPrefix = $this->tenantCodePrefix->forTenant($tenantId);

        do {
            $identifier = $prefix . '_' . $tenantPrefix . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

            $query = $modelClass::query()->where($column, $identifier);

            if ($tenantId !== null) {
                $query->where('tenant_id', $tenantId);
            }
        } while ($query->exists());

        return $identifier;
    }
}
