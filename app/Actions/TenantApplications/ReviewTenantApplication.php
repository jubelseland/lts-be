<?php

namespace App\Actions\TenantApplications;

use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\TenantApplication;
use App\Notifications\TenantApplicationRejectedNotification;
use App\Services\TenantSlugRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Approves or rejects a pending SSB application. Approval provisions the tenant and emails the admin
 * account; rejection emails the applicant the reason. Emails leave only after the review commits.
 */
class ReviewTenantApplication
{
    public function __construct(
        private readonly ProvisionTenantAccount $provisionTenantAccount,
        private readonly TenantSlugRegistry $slugs,
    ) {}

    /** @param array{slug?: ?string, admin_name?: ?string, admin_email?: ?string, admin_password?: ?string} $provisionData */
    public function review(
        TenantApplication $application,
        LtsUser | PlatformUser $reviewer,
        string $status,
        ?string $note = null,
        array $provisionData = [],
    ): TenantApplication {
        if (! in_array($status, [TenantApplication::STATUS_APPROVED, TenantApplication::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages(['status' => 'Keputusan pendaftaran tidak valid.']);
        }

        if ($status === TenantApplication::STATUS_REJECTED && blank($note)) {
            throw ValidationException::withMessages(['review_note' => 'Alasan penolakan wajib diisi.']);
        }

        return DB::transaction(function () use ($application, $reviewer, $status, $note, $provisionData): TenantApplication {
            $lockedApplication = TenantApplication::query()
                ->whereKey($application->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedApplication->status !== TenantApplication::STATUS_PENDING) {
                throw ValidationException::withMessages(['status' => 'Pengajuan ini sudah pernah ditinjau.']);
            }

            $slug = $lockedApplication->slug;

            if ($status === TenantApplication::STATUS_APPROVED) {
                $candidateSlug = filled($provisionData['slug'] ?? null)
                    ? $this->slugs->normalize((string) $provisionData['slug'])
                    : $this->slugs->normalize((string) $lockedApplication->slug);

                if (! $this->slugs->isAvailableForProvisioning(
                    $candidateSlug,
                    exceptApplicationId: (string) $lockedApplication->getKey(),
                )) {
                    throw ValidationException::withMessages(['slug' => 'Slug tidak valid atau sudah digunakan tenant lain.']);
                }

                $slug = $candidateSlug;
            }

            $lockedApplication->forceFill([
                'status' => $status,
                'slug' => $slug,
                'review_note' => $status === TenantApplication::STATUS_REJECTED ? trim((string) $note) : null,
                'reviewed_by' => $reviewer instanceof LtsUser ? $reviewer->getKey() : null,
                'reviewed_by_platform_user_id' => $reviewer instanceof PlatformUser ? $reviewer->getKey() : null,
                'reviewed_at' => now(),
            ])->save();

            if ($status === TenantApplication::STATUS_REJECTED) {
                Notification::route('mail', $lockedApplication->email)
                    ->notify(new TenantApplicationRejectedNotification(
                        academyName: $lockedApplication->academy_name,
                        contactName: $lockedApplication->contact_name,
                        reason: trim((string) $note),
                        applyAgainUrl: route('tenant-applications.create'),
                    ));
            }

            if ($status === TenantApplication::STATUS_APPROVED) {
                if ($lockedApplication->tenant_id === null) {
                    $adminName = trim((string) ($provisionData['admin_name'] ?? $lockedApplication->contact_name));
                    $adminEmail = trim((string) ($provisionData['admin_email'] ?? $lockedApplication->email));

                    ($this->provisionTenantAccount)($lockedApplication, [
                        'name' => $adminName !== '' ? $adminName : $lockedApplication->contact_name,
                        'email' => $adminEmail !== '' ? $adminEmail : $lockedApplication->email,
                        'password' => (string) ($provisionData['admin_password'] ?? ''),
                    ]);
                }
            }

            return $lockedApplication->refresh();
        });
    }
}
