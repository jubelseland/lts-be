<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantApplication;
use Illuminate\Support\Str;

class TenantSubdomainRegistry
{
    /** @var list<string> */
    private const RESERVED = [
        'admin', 'api', 'app', 'assets', 'auth', 'billing', 'cdn', 'dashboard', 'ftp', 'help',
        'lts', 'mail', 'media', 'ns1', 'ns2', 'portal', 'status', 'static', 'support', 'www',
    ];

    public function normalize(string $subdomain): string
    {
        return Str::lower(trim($subdomain));
    }

    public function isValid(string $subdomain): bool
    {
        return preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $subdomain) === 1;
    }

    public function isAvailable(string $subdomain, ?string $exceptTenantId = null): bool
    {
        $subdomain = $this->normalize($subdomain);

        if (! $this->isValid($subdomain) || in_array($subdomain, self::RESERVED, true)) {
            return false;
        }

        $tenantExists = Tenant::query()
            ->where('subdomain', $subdomain)
            ->when($exceptTenantId !== null, fn ($query) => $query->where('id', '<>', $exceptTenantId))
            ->exists();

        if ($tenantExists) {
            return false;
        }

        return ! TenantApplication::query()
            ->where('subdomain', $subdomain)
            ->whereIn('status', [TenantApplication::STATUS_PENDING, TenantApplication::STATUS_APPROVED])
            ->exists();
    }

    public function isAvailableForProvisioning(
        string $subdomain,
        ?string $exceptTenantId = null,
        ?string $exceptApplicationId = null,
    ): bool {
        $subdomain = $this->normalize($subdomain);

        if (! $this->isValid($subdomain) || in_array($subdomain, self::RESERVED, true)) {
            return false;
        }

        return ! Tenant::query()
            ->where('subdomain', $subdomain)
            ->when($exceptTenantId !== null, fn ($query) => $query->where('id', '<>', $exceptTenantId))
            ->exists()
            && ! TenantApplication::query()
                ->where('subdomain', $subdomain)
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
