<?php

namespace App\Services;

use App\Enums\DeploymentMode;
use App\Models\PlatformSetting;
use App\Models\Tenant;
use App\Models\TenantBtnGiroDestination;
use App\Models\TenantBtnGiroDestinationVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TenantBtnGiroDestinationWriter
{
    public function save(Tenant $tenant, ?string $accountNumber, ?string $accountName, User $actor): ?TenantBtnGiroDestination
    {
        abort_unless(
            (string) $actor->tenant_id === (string) $tenant->getKey()
                && ($actor->hasRole('admin') || $actor->hasPermission('tenant.profile.update')),
            403,
        );

        if (PlatformSetting::query()->find(1)?->mode() !== DeploymentMode::SaaSMultiTenant) {
            throw ValidationException::withMessages(['giro_account_number' => 'Pengaturan rekening Tenant hanya tersedia pada mode SaaS multi-tenant.']);
        }

        if ($accountNumber !== null && mb_strlen($accountNumber) > 16) {
            throw ValidationException::withMessages(['giro_account_number' => 'Nomor Giro maksimal 16 karakter.']);
        }

        if ($accountName !== null && mb_strlen($accountName) > 150) {
            throw ValidationException::withMessages(['giro_account_name' => 'Nama rekening maksimal 150 karakter.']);
        }

        if ($accountNumber !== null && trim($accountNumber) === '') {
            $accountNumber = null;
        }

        if ($accountName !== null && trim($accountName) === '') {
            $accountName = null;
        }

        return DB::transaction(function () use ($tenant, $accountNumber, $accountName, $actor): ?TenantBtnGiroDestination {
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $destination = TenantBtnGiroDestination::query()->where('tenant_id', $tenant->getKey())->lockForUpdate()->first();

            if ($destination === null && $accountNumber === null && $accountName === null) {
                return null;
            }

            if ($destination !== null && $accountNumber === null && $accountName === null) {
                return $destination;
            }

            $finalNumber = $accountNumber ?? $destination?->account_number_encrypted;
            $finalName = $accountName ?? $destination?->account_name_encrypted;

            if (blank($finalNumber) xor blank($finalName)) {
                throw ValidationException::withMessages(['giro_account_number' => 'Nomor Giro dan nama rekening harus diisi bersama.']);
            }

            if ($destination === null) {
                $destination = new TenantBtnGiroDestination;
                $destination->tenant_id = $tenant->getKey();
                $destination->bank_identifier = 'BTN';
                $destination->version = 0;
            }

            if ($accountNumber !== null) {
                $destination->account_number_encrypted = $accountNumber;
                $destination->account_number_last4 = mb_substr($accountNumber, -4);
            }

            if ($accountName !== null) {
                $destination->account_name_encrypted = $accountName;
            }

            $destination->version++;
            $destination->updated_by_user_id = $actor->getKey();
            $destination->save();

            TenantBtnGiroDestinationVersion::query()->create([
                'tenant_btn_giro_destination_id' => $destination->getKey(),
                'tenant_id' => $tenant->getKey(),
                'version' => $destination->version,
                'account_number_encrypted' => $destination->account_number_encrypted,
                'account_number_last4' => $destination->account_number_last4,
                'account_name_encrypted' => $destination->account_name_encrypted,
                'changed_by_user_id' => $actor->getKey(),
                'created_at' => now(),
            ]);

            return $destination->refresh();
        });
    }
}
