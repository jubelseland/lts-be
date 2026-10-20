<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PhoneConflictAuditSourceReader
{
    /**
     * @return list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: string, identity_key: string, ownership_confidence: 'confirmed'|'review'}>
     */
    public function read(): array
    {
        $sources = [];

        DB::table('tenants')
            ->select(['id', 'phone', 'admin_contacts'])
            ->orderBy('id')
            ->chunkById(500, function ($tenants) use (&$sources): void {
                foreach ($tenants as $tenant) {
                    $tenantId = (string) $tenant->id;

                    $this->append($sources, 'tenants', $tenantId, 'phone', $tenantId, $tenant->phone, 'tenant:' . $tenantId, 'confirmed');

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
                        $contactId = is_string($contact['contact_id'] ?? null) && Str::isUuid($contact['contact_id'])
                            ? strtolower($contact['contact_id'])
                            : null;
                        $this->append(
                            $sources,
                            'tenants',
                            $tenantId,
                            'admin_contacts[' . $index . '].number',
                            $tenantId,
                            $number,
                            $contactId !== null
                                ? 'tenant-contact-id:' . $contactId
                                : 'tenant-contact:' . $tenantId . ':' . $index,
                            $contactId !== null ? 'confirmed' : 'review',
                        );
                    }
                }
            });

        $this->readPhoneTable($sources, 'students', 'user_id');
        $this->readPhoneTable($sources, 'employees', 'user_id');
        $this->readPhoneTable($sources, 'student_guardians', null);
        $this->readPhoneTable($sources, 'health_partners', null);

        return $sources;
    }

    /**
     * @param  list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: string, identity_key: string, ownership_confidence: 'confirmed'|'review'}>  $sources
     */
    private function readPhoneTable(array &$sources, string $table, ?string $userColumn): void
    {
        $columns = ['id', 'tenant_id', 'phone'];

        if ($userColumn !== null) {
            $columns[] = $userColumn;
        }

        DB::table($table)
            ->select($columns)
            ->orderBy('id')
            ->chunkById(500, function ($records) use (&$sources, $table, $userColumn): void {
                foreach ($records as $record) {
                    $recordId = (string) $record->id;
                    $userId = $userColumn !== null ? ($record->{$userColumn} ?? null) : null;
                    $identityKey = $userId !== null
                        ? 'user:' . (string) $userId
                        : strtolower(rtrim($table, 's')) . ':' . $recordId;

                    $this->append(
                        $sources,
                        $table,
                        $recordId,
                        'phone',
                        isset($record->tenant_id) ? (string) $record->tenant_id : null,
                        $record->phone,
                        $identityKey,
                        $this->ownershipConfidenceFor($table),
                    );
                }
            });
    }

    /**
     * @param  list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: string, identity_key: string, ownership_confidence: 'confirmed'|'review'}>  $sources
     * @param  'confirmed'|'review'  $ownershipConfidence
     */
    private function append(
        array &$sources,
        string $table,
        string $id,
        string $field,
        ?string $tenantId,
        mixed $phone,
        string $identityKey,
        string $ownershipConfidence,
    ): void {
        if (is_int($phone)) {
            $phone = (string) $phone;
        }

        if (! is_string($phone) || trim($phone) === '') {
            return;
        }

        $sources[] = [
            'source_table' => $table,
            'source_id' => $id,
            'field' => $field,
            'tenant_id' => $tenantId,
            'raw_phone' => $phone,
            'identity_key' => $identityKey,
            'ownership_confidence' => $ownershipConfidence,
        ];
    }

    /** @return 'confirmed'|'review' */
    private function ownershipConfidenceFor(string $table): string
    {
        return $table === 'student_guardians' ? 'review' : 'confirmed';
    }
}
