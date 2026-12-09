<?php

namespace App\Imports\Concerns;

use App\Exceptions\PhoneNumberValidationException;
use App\Models\IdentityPhone;
use App\Services\PhoneNumberNormalizer;
use Illuminate\Support\Facades\Schema;

trait ChecksPhoneRegistry
{
    /**
     * Memeriksa nomor telepon terhadap registry identitas tanpa menulis apa pun.
     * Tidak menghasilkan error bila penulisan registry dimatikan.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  string  $ownerTable  tabel pemilik nomor (students/employees)
     * @return array<int, array<int, string>> error per indeks baris
     */
    protected function phoneRegistryErrors(array $rows, string $phoneField, string $ownerTable): array
    {
        if (! config('phone_registry.writes_enabled', false)) {
            return [];
        }

        $errorsByRow = [];
        $registryReady = Schema::hasTable('canonical_identities')
            && Schema::hasTable('identity_phones')
            && Schema::hasColumn($ownerTable, 'canonical_identity_id');
        $numbersByRow = [];

        if ($registryReady) {
            $normalizer = app(PhoneNumberNormalizer::class);

            foreach ($rows as $index => $row) {
                if (! filled($row[$phoneField] ?? null)) {
                    continue;
                }

                try {
                    $numbersByRow[$index] = $normalizer->normalize((string) $row[$phoneField], config('phone_registry.default_region'));
                } catch (PhoneNumberValidationException) {
                    $errorsByRow[$index][] = 'Nomor telepon tidak valid. Periksa format dan kode negara.';
                }
            }
        }

        $claims = $registryReady && $numbersByRow !== []
            ? IdentityPhone::query()->whereIn('phone_e164', array_values($numbersByRow))->get()->keyBy('phone_e164')
            : collect();
        $seenNumbers = [];

        foreach ($rows as $index => $row) {
            if (! filled($row[$phoneField] ?? null) || isset($errorsByRow[$index])) {
                continue;
            }

            if (! $registryReady) {
                $errorsByRow[$index][] = 'Registry telepon belum siap untuk perubahan ini. Hubungi administrator.';

                continue;
            }

            $phoneE164 = $numbersByRow[$index];
            $claim = $claims->get($phoneE164);

            if ($claim instanceof IdentityPhone) {
                $errorsByRow[$index][] = $claim->getRawOriginal('claim_status') === 'released'
                    ? 'Nomor telepon memiliki riwayat klaim dan perlu ditinjau.'
                    : 'Nomor telepon sudah digunakan identitas lain.';
            } elseif (isset($seenNumbers[$phoneE164])) {
                $errorsByRow[$index][] = 'Nomor telepon hanya boleh dicantumkan satu kali dalam satu file import.';
            } else {
                $seenNumbers[$phoneE164] = true;
            }
        }

        return $errorsByRow;
    }
}
