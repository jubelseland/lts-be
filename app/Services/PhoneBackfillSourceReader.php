<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * @phpstan-type PhoneBackfillSource array{
 *     source_table: string,
 *     source_id: string,
 *     field: string,
 *     tenant_id: ?string,
 *     raw_phone: ?string,
 *     identity_key: string,
 *     ownership_clear: bool,
 *     ownership_note: string,
 *     canonical_identity_id: ?string,
 *     related_coach_profile_ids: list<string>
 * }
 */
class PhoneBackfillSourceReader
{
    /**
     * @return list<PhoneBackfillSource>
     */
    public function read(): array
    {
        $sources = [];
        $coachProfilesByEmployee = [];

        foreach (DB::table('coach_profiles')->select(['id', 'employee_id'])->orderBy('id')->get() as $coachProfile) {
            $coachProfilesByEmployee[(string) $coachProfile->employee_id][] = (string) $coachProfile->id;
        }

        $tenantsHaveIdentityReference = Schema::hasColumn('tenants', 'canonical_identity_id');
        $contactMappingsAvailable = Schema::hasTable('tenant_admin_contact_phones');

        DB::table('tenants')
            ->select($tenantsHaveIdentityReference
                ? ['id', 'phone', 'admin_contacts', 'canonical_identity_id']
                : ['id', 'phone', 'admin_contacts'])
            ->orderBy('id')
            ->chunkById(500, function ($tenants) use (&$sources, $tenantsHaveIdentityReference, $contactMappingsAvailable): void {
                foreach ($tenants as $tenant) {
                    $tenantId = (string) $tenant->id;
                    $identityId = $tenantsHaveIdentityReference && $tenant->canonical_identity_id !== null
                        ? (string) $tenant->canonical_identity_id
                        : null;
                    $this->appendSource($sources, $this->source(
                        'tenants',
                        $tenantId,
                        'phone',
                        $tenantId,
                        $tenant->phone,
                        'tenant-organization:' . $tenantId,
                        true,
                        'Nomor resmi milik organisasi Tenant; kontak admin merupakan pemilik yang terpisah.',
                        $identityId,
                    ));

                    $contacts = $tenant->admin_contacts;

                    if (is_string($contacts)) {
                        $contacts = json_decode($contacts, true);
                    }

                    if (! is_array($contacts)) {
                        continue;
                    }

                    foreach (array_values($contacts) as $index => $contact) {
                        if (! is_array($contact)) {
                            continue;
                        }

                        $number = $contact['number'] ?? (($contact['type'] ?? null) === 'phone' ? ($contact['value'] ?? null) : null);

                        if (! is_string($number) && ! is_int($number)) {
                            $number = null;
                        }

                        $contactId = is_string($contact['contact_id'] ?? null) && Str::isUuid($contact['contact_id'])
                            ? strtolower($contact['contact_id'])
                            : null;
                        $mapping = $contactMappingsAvailable && $contactId !== null
                            ? DB::table('tenant_admin_contact_phones')
                                ->where('tenant_id', $tenantId)
                                ->where('contact_id', $contactId)
                                ->first()
                            : null;
                        $canonicalIdentityId = $mapping !== null ? (string) $mapping->canonical_identity_id : null;
                        $identityKey = $canonicalIdentityId !== null
                            ? 'canonical:' . $canonicalIdentityId
                            : ($contactId !== null ? 'tenant-contact-id:' . $contactId : 'tenant-contact:' . $tenantId . ':' . $index);
                        $ownershipIsClear = $contactId !== null;
                        $ownershipNote = $ownershipIsClear
                            ? 'Kontak admin memiliki contact_id stabil dan merupakan pemilik terpisah dari organisasi Tenant.'
                            : 'Kontak admin belum memiliki contact_id stabil; atribusi pemilik perlu ditinjau.';

                        $this->appendSource($sources, $this->source(
                            'tenants',
                            $tenantId,
                            'admin_contacts[' . $index . '].number',
                            $tenantId,
                            $number === null ? null : (string) $number,
                            $identityKey,
                            $ownershipIsClear,
                            $ownershipNote,
                            $canonicalIdentityId,
                        ));
                    }
                }
            });

        $this->readPhoneTable($sources, 'students', 'person', true, $coachProfilesByEmployee);
        $this->readPhoneTable($sources, 'employees', 'person', true, $coachProfilesByEmployee);
        $this->readPhoneTable($sources, 'student_guardians', 'guardian', true, $coachProfilesByEmployee);
        $this->readPhoneTable($sources, 'health_partners', 'organization_contact', true, $coachProfilesByEmployee);

        usort($sources, static fn (array $left, array $right): int => [
            $left['source_table'], $left['source_id'], $left['field'],
        ] <=> [
            $right['source_table'], $right['source_id'], $right['field'],
        ]);

        return $sources;
    }

    /**
     * @param  list<PhoneBackfillSource>  $sources
     * @param  array<string, list<string>>  $coachProfilesByEmployee
     */
    private function readPhoneTable(
        array &$sources,
        string $table,
        string $identityPrefix,
        bool $ownershipClear,
        array $coachProfilesByEmployee,
    ): void {
        $hasIdentityReference = Schema::hasColumn($table, 'canonical_identity_id');
        $columns = ['id', 'tenant_id', 'phone'];

        if (in_array($table, ['students', 'employees'], true)) {
            $columns[] = 'user_id';
        }

        if ($hasIdentityReference) {
            $columns[] = 'canonical_identity_id';
        }

        DB::table($table)
            ->select($columns)
            ->orderBy('id')
            ->chunkById(500, function ($records) use (&$sources, $table, $identityPrefix, $ownershipClear, $hasIdentityReference, $coachProfilesByEmployee): void {
                foreach ($records as $record) {
                    $recordId = (string) $record->id;
                    $userId = isset($record->user_id) ? (string) $record->user_id : null;
                    $identityKey = $userId !== null
                        ? 'user:' . $userId
                        : $identityPrefix . ':' . $recordId;
                    $identityId = $hasIdentityReference && $record->canonical_identity_id !== null
                        ? (string) $record->canonical_identity_id
                        : null;
                    $relatedCoachProfiles = $table === 'employees'
                        ? ($coachProfilesByEmployee[$recordId] ?? [])
                        : [];

                    $this->appendSource($sources, $this->source(
                        $table,
                        $recordId,
                        'phone',
                        isset($record->tenant_id) ? (string) $record->tenant_id : null,
                        $record->phone,
                        $identityKey,
                        $ownershipClear,
                        $table === 'student_guardians'
                            ? 'Guardian adalah identitas terpisah; kecocokan telepon antarbaris tidak membuktikan orang yang sama.'
                            : ($userId !== null
                                ? 'user_id menunjukkan akun yang sama, tetapi alur aplikasi melarang satu akun dipakai Student dan Employee sekaligus; perlu pemeriksaan.'
                                : 'Baris profil menjadi kandidat identitas terpisah; nama atau nomor tidak digunakan untuk menggabungkan.'),
                        $identityId,
                        $relatedCoachProfiles,
                    ));
                }
            });
    }

    /**
     * @param  list<string>  $relatedCoachProfileIds
     * @return PhoneBackfillSource
     */
    private function source(
        string $table,
        string $id,
        string $field,
        ?string $tenantId,
        mixed $phone,
        string $identityKey,
        bool $ownershipClear,
        string $ownershipNote,
        ?string $canonicalIdentityId,
        array $relatedCoachProfileIds = [],
    ): array {
        if (is_int($phone)) {
            $phone = (string) $phone;
        }

        return [
            'source_table' => $table,
            'source_id' => $id,
            'field' => $field,
            'tenant_id' => $tenantId,
            'raw_phone' => is_string($phone) && trim($phone) !== '' ? $phone : null,
            'identity_key' => $identityKey,
            'ownership_clear' => $ownershipClear,
            'ownership_note' => $ownershipNote,
            'canonical_identity_id' => $canonicalIdentityId,
            'related_coach_profile_ids' => $relatedCoachProfileIds,
        ];
    }

    /**
     * @param  list<PhoneBackfillSource>  $sources
     *
     * @param-out list<PhoneBackfillSource> $sources
     *
     * @param  PhoneBackfillSource  $source
     */
    private function appendSource(array &$sources, array $source): void
    {
        $sources[] = $source;
    }
}
