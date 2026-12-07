<?php

namespace App\Actions\TenantApplications;

use App\Models\LtsUser;
use App\Models\TenantApplication;
use App\Notifications\TenantApplicationApprovedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class ReviewTenantApplication
{
    public function review(TenantApplication $application, LtsUser $reviewer, string $status, ?string $note = null): TenantApplication
    {
        if (! in_array($status, [TenantApplication::STATUS_APPROVED, TenantApplication::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages(['status' => 'Keputusan pendaftaran tidak valid.']);
        }

        if ($status === TenantApplication::STATUS_REJECTED && blank($note)) {
            throw ValidationException::withMessages(['review_note' => 'Alasan penolakan wajib diisi.']);
        }

        return DB::transaction(function () use ($application, $reviewer, $status, $note): TenantApplication {
            $lockedApplication = TenantApplication::query()
                ->whereKey($application->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedApplication->status !== TenantApplication::STATUS_PENDING) {
                throw ValidationException::withMessages(['status' => 'Pengajuan ini sudah pernah ditinjau.']);
            }

            $lockedApplication->forceFill([
                'status' => $status,
                'review_note' => $status === TenantApplication::STATUS_REJECTED ? trim((string) $note) : null,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
            ])->save();

            if ($status === TenantApplication::STATUS_APPROVED) {
                Notification::sendNow(
                    Notification::route('mail', $lockedApplication->email),
                    new TenantApplicationApprovedNotification($lockedApplication->contact_name, $lockedApplication->academy_name),
                );
            }

            return $lockedApplication->refresh();
        });
    }
}
