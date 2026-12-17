<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantApplication;
use Illuminate\Support\Str;

class TenantSlugRegistry
{
    public function normalize(string $slug): string
    {
        return Str::lower(trim($slug));
    }

    public function isValid(string $slug): bool
    {
        return preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $slug) === 1;
    }

    public function isAvailable(string $slug, ?string $exceptTenantId = null): bool
    {
        $slug = $this->normalize($slug);

        if (! $this->isValid($slug)) {
            return false;
        }

        $tenantExists = Tenant::query()
            ->where('slug', $slug)
            ->when($exceptTenantId !== null, fn ($query) => $query->where('id', '<>', $exceptTenantId))
            ->exists();

        if ($tenantExists) {
            return false;
        }

        return ! TenantApplication::query()
            ->where('slug', $slug)
            ->whereIn('status', [TenantApplication::STATUS_PENDING, TenantApplication::STATUS_APPROVED])
            ->exists();
    }

    public function isAvailableForProvisioning(
        string $slug,
        ?string $exceptTenantId = null,
        ?string $exceptApplicationId = null,
    ): bool {
        $slug = $this->normalize($slug);

        if (! $this->isValid($slug)) {
            return false;
        }

        return ! Tenant::query()
            ->where('slug', $slug)
            ->when($exceptTenantId !== null, fn ($query) => $query->where('id', '<>', $exceptTenantId))
            ->exists()
            && ! TenantApplication::query()
                ->where('slug', $slug)
                ->where('status', TenantApplication::STATUS_PENDING)
                ->when($exceptApplicationId !== null, fn ($query) => $query->where('id', '<>', $exceptApplicationId))
                ->exists();
    }

    public function suggest(string $source, ?string $exceptTenantId = null): string
    {
        $base = Str::slug($source) ?: 'ssb';
        $base = substr($base, 0, 55);
        $candidate = $base;
        $suffix = 2;

        while (! $this->isAvailable($candidate, $exceptTenantId)) {
            $candidate = substr($base, 0, 62 - strlen((string) $suffix)) . '-' . $suffix;
            $suffix++;
        }

        return $candidate;
    }
}
