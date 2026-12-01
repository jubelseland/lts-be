<?php

namespace App\Services;

use App\Models\Tenant;

final class TenantReviewService
{
    public function fingerprint(?string $ipAddress): ?string
    {
        if (blank($ipAddress)) {
            return null;
        }

        return hash_hmac('sha256', $ipAddress, (string) config('app.key'));
    }

    public function hasReviewed(Tenant $tenant, ?string $ipAddress): bool
    {
        $fingerprint = $this->fingerprint($ipAddress);

        return $fingerprint !== null
            && $tenant->reviews()->where('ip_fingerprint', $fingerprint)->exists();
    }
}
