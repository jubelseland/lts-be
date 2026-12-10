<?php

namespace App\Services;

use App\Enums\CanonicalIdentityKind;
use App\Exceptions\PhoneClaimConflict;
use App\Models\CanonicalIdentity;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class TenantAdminContactPhoneWriter
{
    public function __construct(
        private readonly PhoneNumberNormalizer $normalizer,
        private readonly PhoneClaimService $claims,
    ) {}

    public function sync(Tenant $tenant, mixed $originalContacts): void
    {
        if (! Schema::hasTable('tenant_admin_contact_phones')
            || ! Schema::hasTable('canonical_identities')
            || ! Schema::hasTable('identity_phones')) {
            throw new PhoneClaimConflict('registry_not_ready');
        }

        $contacts = $this->contacts($tenant->getAttribute('admin_contacts'));
        $previousContacts = $this->contacts($originalContacts);
        $previousContactIds = [];

        foreach ($previousContacts as $previousContact) {
            if (! is_array($previousContact)) {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }

            $previousPhone = $previousContact['number'] ?? (($previousContact['type'] ?? null) === 'phone' ? ($previousContact['value'] ?? null) : null);

            if (is_string($previousPhone) && trim($previousPhone) !== '' && ! is_string($previousContact['contact_id'] ?? null)) {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }

            if (is_string($previousContact['contact_id'] ?? null) && Str::isUuid($previousContact['contact_id'])) {
                $previousContactIds[strtolower($previousContact['contact_id'])] = true;
            }
        }

        $contactIds = [];

        foreach ($contacts as $contact) {
            if (! is_array($contact)
                || ! is_string($contact['contact_id'] ?? null)
                || ! Str::isUuid($contact['contact_id'])) {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }

            $contactId = strtolower($contact['contact_id']);
            $phone = $contact['number'] ?? (($contact['type'] ?? null) === 'phone' ? ($contact['value'] ?? null) : null);

            if (! is_string($phone) || trim($phone) === '') {
                throw new PhoneClaimConflict('registry_not_ready');
            }

            if (isset($contactIds[$contactId])) {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }

            $contactIds[$contactId] = true;
            $region = str_starts_with(trim($phone), '+') ? null : config('phone_registry.default_region');
            $phoneE164 = $this->normalizer->normalize($phone, $region);
            $mapping = DB::table('tenant_admin_contact_phones')
                ->where('contact_id', $contactId)
                ->lockForUpdate()
                ->first();

            if ($mapping !== null && (string) $mapping->tenant_id !== (string) $tenant->getKey()) {
                throw new PhoneClaimConflict('owned_by_another_identity');
            }

            if ($mapping === null) {
                if (isset($previousContactIds[$contactId])) {
                    throw new PhoneClaimConflict('identity_not_backfilled');
                }

                $identity = CanonicalIdentity::query()->create(['identity_kind' => CanonicalIdentityKind::Person]);
                $this->claims->changePrimary($identity, $phone, $region);
                DB::table('tenant_admin_contact_phones')->insert([
                    'contact_id' => $contactId,
                    'tenant_id' => $tenant->getKey(),
                    'canonical_identity_id' => $identity->getKey(),
                    'phone_e164' => $phoneE164,
                    'removed_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                continue;
            }

            $identity = CanonicalIdentity::query()->find($mapping->canonical_identity_id);

            if (! $identity instanceof CanonicalIdentity) {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }

            if ($identity->getRawOriginal('identity_kind') !== CanonicalIdentityKind::Person->value) {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }

            $mappedClaimExists = $identity->phones()
                ->where('phone_e164', $mapping->phone_e164)
                ->whereIn('claim_status', ['active', 'reserved'])
                ->exists();

            if (! $mappedClaimExists) {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }

            $this->claims->changePrimary($identity, $phone, $region);
            DB::table('tenant_admin_contact_phones')->where('contact_id', $contactId)->update([
                'phone_e164' => $phoneE164,
                'removed_at' => null,
                'updated_at' => now(),
            ]);
        }

        $removedContacts = DB::table('tenant_admin_contact_phones')
            ->where('tenant_id', $tenant->getKey());

        if ($contactIds !== []) {
            $removedContacts->whereNotIn('contact_id', array_keys($contactIds));
        }

        $removedContacts->whereNull('removed_at')->update([
            'removed_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return list<mixed> */
    private function contacts(mixed $contacts): array
    {
        if ($contacts === null || $contacts === '') {
            return [];
        }

        if (is_string($contacts)) {
            $contacts = json_decode($contacts, true);
        }

        if (! is_array($contacts)) {
            throw new PhoneClaimConflict('registry_not_ready');
        }

        return array_values($contacts);
    }
}
