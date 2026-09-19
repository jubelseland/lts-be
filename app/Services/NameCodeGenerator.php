<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class NameCodeGenerator
{
    /**
     * Generate a tenant-scoped, name-based identifier with a random six-digit suffix.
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

        do {
            $identifier = $prefix . '_' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            $query = $modelClass::query()->where($column, $identifier);

            if ($tenantId !== null) {
                $query->where('tenant_id', $tenantId);
            }
        } while ($tenantId !== null && $query->exists());

        return $identifier;
    }
}
