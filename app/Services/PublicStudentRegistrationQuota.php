<?php

namespace App\Services;

use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use Illuminate\Validation\ValidationException;

final class PublicStudentRegistrationQuota
{
    /** @return array{total: ?int, applicants: int, remaining: ?int, is_full: bool} */
    public function summarize(Tenant $tenant, ?TenantCmsProfile $profile = null): array
    {
        $profile ??= $tenant->cmsProfile;
        $total = $profile?->registration_quota;
        $applicants = $this->applicantCount((string) $tenant->getKey());
        $remaining = $total === null ? null : max(0, $total - $applicants);

        return [
            'total' => $total,
            'applicants' => $applicants,
            'remaining' => $remaining,
            'is_full' => $remaining === 0,
        ];
    }

    public function hasAvailableSlots(Tenant $tenant, ?TenantCmsProfile $profile = null): bool
    {
        return ! $this->summarize($tenant, $profile)['is_full'];
    }

    public function lockAndAssertAvailable(Tenant $tenant): void
    {
        $profile = TenantCmsProfile::query()
            ->where('tenant_id', $tenant->getKey())
            ->lockForUpdate()
            ->first();

        if ($profile === null || ! $this->hasAvailableSlots($tenant, $profile)) {
            throw ValidationException::withMessages([
                'registration' => 'Kuota pendaftaran akademi sudah penuh.',
            ]);
        }
    }

    private function applicantCount(string $tenantId): int
    {
        return Student::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('registration_consent_at')
            ->whereIn('registration_status', ['submitted', 'under_review', 'accepted', 'waitlisted'])
            ->count();
    }
}
