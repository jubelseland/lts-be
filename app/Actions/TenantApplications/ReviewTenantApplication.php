<?php

namespace App\Actions\TenantApplications;

use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\TenantApplication;
use App\Notifications\TenantApplicationApprovedNotification;
use App\Services\TenantSubdomainRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class ReviewTenantApplication
{
    public function __construct(
        private readonly ProvisionTenantAccount $provisionTenantAccount,
        private readonly TenantSubdomainRegistry $subdomains,
    ) {}

    /** @param array{subdomain?: ?string, admin_name?: ?string, admin_email?: ?string} $provisionData */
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

            $subdomain = $lockedApplication->subdomain;

            if ($status === TenantApplication::STATUS_APPROVED) {
                $candidateSubdomain = filled($provisionData['subdomain'] ?? null)
                    ? $this->subdomains->normalize((string) $provisionData['subdomain'])
                    : $this->subdomains->normalize((string) $lockedApplication->subdomain);

                if (! $this->subdomains->isAvailableForProvisioning(
                    $candidateSubdomain,
                    exceptApplicationId: (string) $lockedApplication->getKey(),
                )) {
                    throw ValidationException::withMessages(['subdomain' => 'Subdomain tidak valid atau sudah digunakan tenant lain.']);
                }

                $subdomain = $candidateSubdomain;
            }

            $lockedApplication->forceFill([
                'status' => $status,
                'subdomain' => $subdomain,
                'review_note' => $status === TenantApplication::STATUS_REJECTED ? trim((string) $note) : null,
                'reviewed_by' => $reviewer instanceof LtsUser ? $reviewer->getKey() : null,
                'reviewed_by_platform_user_id' => $reviewer instanceof PlatformUser ? $reviewer->getKey() : null,
                'reviewed_at' => now(),
            ])->save();

            if ($status === TenantApplication::STATUS_APPROVED) {
                if ($lockedApplication->tenant_id === null) {
                    $adminName = trim((string) ($provisionData['admin_name'] ?? $lockedApplication->contact_name));
                    $adminEmail = trim((string) ($provisionData['admin_email'] ?? $lockedApplication->email));

                    ($this->provisionTenantAccount)($lockedApplication, [
                        'name' => $adminName !== '' ? $adminName : $lockedApplication->contact_name,
                        'email' => $adminEmail !== '' ? $adminEmail : $lockedApplication->email,
                    ]);
                }

                Notification::sendNow(
                    Notification::route('mail', $lockedApplication->email),
                    new TenantApplicationApprovedNotification($lockedApplication->contact_name, $lockedApplication->academy_name),
                );
            }

            return $lockedApplication->refresh();
        });
    }
}
