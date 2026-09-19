<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\HealthPartner;
use App\Models\Injury;
use App\Models\InjuryReferral;
use App\Models\User;
use App\Support\DocumentStorage;
use App\Support\TenantTimezone;
use Illuminate\Http\UploadedFile;

final class InjuryReferralService
{
    /** @param array<string, mixed> $data */
    public function create(User $user, Injury $injury, array $data): InjuryReferral
    {
        $this->ensureAccess($user, $injury, 'referral.create');
        $this->ensurePartner($user, (string) $data['health_partner_id']);
        $data['document_path'] = $this->storeDocument($data['document_path'] ?? null);

        $referral = InjuryReferral::query()->create([
            'tenant_id' => $user->tenant_id,
            'injury_id' => $injury->id,
            'referred_by' => $user->id,
            'status' => $data['status'] ?? 'referred',
            'referral_date' => $data['referral_date'] ?? TenantTimezone::todayForUser($user)->toDateString(),
            ...$data,
        ]);
        $injury->update(['status' => 'referred']);

        return $referral;
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, InjuryReferral $referral, array $data): InjuryReferral
    {
        $this->ensureReferralAccess($user, $referral, 'referral.update');
        $previousPath = $referral->document_path;

        if (array_key_exists('document_path', $data)) {
            $data['document_path'] = $this->storeDocument($data['document_path']);
        }
        $referral->update($data);

        if ($referral->document_path !== $previousPath) {
            DocumentStorage::delete($previousPath);
        }

        return $referral->refresh();
    }

    public function complete(User $user, InjuryReferral $referral): InjuryReferral
    {
        $this->ensureReferralAccess($user, $referral, 'referral.complete');
        $referral->update(['status' => 'completed']);

        return $referral->refresh();
    }

    private function ensurePartner(User $user, string $partnerId): void
    {
        if (! HealthPartner::query()->where('tenant_id', $user->tenant_id)->whereKey($partnerId)->exists()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Mitra kesehatan tidak ditemukan', 404);
        }
    }

    private function ensureAccess(User $user, Injury $injury, string $permission): void
    {
        if ((string) $injury->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Cedera tidak ditemukan', 404);
        }

        if (! $user->hasRole('admin') && ! $user->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola rujukan', 403);
        }
    }

    private function ensureReferralAccess(User $user, InjuryReferral $referral, string $permission): void
    {
        if ((string) $referral->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Rujukan tidak ditemukan', 404);
        }

        if (! $user->hasRole('admin') && ! $user->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola rujukan', 403);
        }
    }

    private function storeDocument(mixed $document): mixed
    {
        if ($document instanceof UploadedFile) {
            return DocumentStorage::store($document, 'injuries/referrals');
        }

        if (is_string($document) && filled($document)) {
            DocumentStorage::assertManagedPath($document, 'injuries/referrals');
        }

        return $document;
    }
}
