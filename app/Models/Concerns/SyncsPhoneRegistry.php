<?php

namespace App\Models\Concerns;

use App\Exceptions\PhoneClaimConflict;
use App\Exceptions\PhoneNumberValidationException;
use App\Models\Tenant;
use App\Services\PhoneRegistryWriter;
use App\Services\TenantAdminContactPhoneWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

trait SyncsPhoneRegistry
{
    public function save(array $options = []): bool
    {
        if (! config('phone_registry.writes_enabled', false)) {
            return parent::save($options);
        }

        if (! $this->isDirty('phone') && ! ($this instanceof Tenant && $this->isDirty('admin_contacts'))) {
            return parent::save($options);
        }

        return DB::transaction(function () use ($options): bool {
            $syncAdminContacts = $this instanceof Tenant && $this->isDirty('admin_contacts');
            $originalAdminContacts = $syncAdminContacts ? $this->getRawOriginal('admin_contacts') : null;

            if ($this->isDirty('phone')) {
                try {
                    app(PhoneRegistryWriter::class)->prepareOwnerPhone($this);
                } catch (PhoneNumberValidationException | PhoneClaimConflict $exception) {
                    throw ValidationException::withMessages([
                        'phone' => $this->safePhoneError($exception),
                    ]);
                }
            }

            $saved = parent::save($options);

            if ($saved && $syncAdminContacts && $this instanceof Tenant) {
                try {
                    app(TenantAdminContactPhoneWriter::class)->sync($this, $originalAdminContacts);
                } catch (PhoneNumberValidationException | PhoneClaimConflict $exception) {
                    throw ValidationException::withMessages([
                        'admin_contacts' => $this->safePhoneError($exception),
                    ]);
                }
            }

            return $saved;
        });
    }

    private function safePhoneError(PhoneNumberValidationException | PhoneClaimConflict $exception): string
    {
        if ($exception instanceof PhoneNumberValidationException) {
            return 'Nomor telepon tidak valid. Periksa format dan kode negara.';
        }

        return match ($exception->reason) {
            'owned_by_another_identity' => 'Nomor telepon sudah digunakan identitas lain.',
            'historical_claim_requires_review' => 'Nomor telepon memiliki riwayat klaim dan perlu ditinjau.',
            'identity_not_backfilled', 'registry_not_ready' => 'Registry telepon belum siap untuk perubahan ini. Hubungi administrator.',
            default => 'Nomor telepon tidak dapat disimpan dalam kondisi registry saat ini.',
        };
    }
}
