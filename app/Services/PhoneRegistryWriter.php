<?php

namespace App\Services;

use App\Enums\CanonicalIdentityKind;
use App\Exceptions\PhoneClaimConflict;
use App\Models\CanonicalIdentity;
use App\Models\Employee;
use App\Models\HealthPartner;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use LogicException;

final class PhoneRegistryWriter
{
    public function __construct(
        private readonly PhoneClaimService $claims,
    ) {}

    public function prepareOwnerPhone(Model $owner): void
    {
        if (! in_array($owner::class, [Tenant::class, Student::class, Employee::class, StudentGuardian::class, HealthPartner::class], true)) {
            throw new LogicException('Unsupported phone owner model.');
        }

        if (! Schema::hasTable('canonical_identities')
            || ! Schema::hasTable('identity_phones')
            || ! Schema::hasColumn($owner->getTable(), 'canonical_identity_id')) {
            throw new PhoneClaimConflict('registry_not_ready');
        }

        if ($owner->exists) {
            $persistedOwner = $owner->newQuery()
                ->whereKey($owner->getKey())
                ->lockForUpdate()
                ->first();

            if ($persistedOwner !== null) {
                $persistedIdentityId = $persistedOwner->getAttribute('canonical_identity_id');
                $requestedIdentityId = $owner->getAttribute('canonical_identity_id');

                if ($requestedIdentityId !== null
                    && $persistedIdentityId !== null
                    && (string) $requestedIdentityId !== (string) $persistedIdentityId) {
                    throw new PhoneClaimConflict('identity_not_backfilled');
                }

                if ($requestedIdentityId === null && $persistedIdentityId !== null) {
                    $owner->setAttribute('canonical_identity_id', $persistedIdentityId);
                }
            }
        }

        $phone = $owner->getAttribute('phone');
        $originalPhone = $owner->getRawOriginal('phone');
        $identityId = $owner->getAttribute('canonical_identity_id');

        if ($phone === null || trim((string) $phone) === '') {
            if ($originalPhone !== null && trim((string) $originalPhone) !== '' && $identityId === null) {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }

            return;
        }

        if (! $owner->exists && $identityId === null) {
            $identity = $this->findProvenPersonIdentity($owner) ?? CanonicalIdentity::query()->create([
                'identity_kind' => $this->identityKindFor($owner),
            ]);
            $owner->setAttribute('canonical_identity_id', $identity->getKey());
            $identityId = $identity->getKey();
        } elseif ($identityId === null) {
            if ($originalPhone !== null && trim((string) $originalPhone) !== '') {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }

            $identity = CanonicalIdentity::query()->create([
                'identity_kind' => $this->identityKindFor($owner),
            ]);
            $owner->setAttribute('canonical_identity_id', $identity->getKey());
            $identityId = $identity->getKey();
        }

        $identity = CanonicalIdentity::query()->find($identityId);

        if (! $identity instanceof CanonicalIdentity) {
            throw new PhoneClaimConflict('identity_not_backfilled');
        }

        if ($identity->getRawOriginal('identity_kind') !== $this->identityKindFor($owner)->value) {
            throw new PhoneClaimConflict('identity_not_backfilled');
        }

        if ($originalPhone !== null && trim((string) $originalPhone) !== '') {
            if (! $identity->phones()->where('is_primary', true)->whereIn('claim_status', ['active', 'reserved'])->exists()) {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }
        }

        $region = str_starts_with(trim((string) $phone), '+') ? null : config('phone_registry.default_region');
        $phoneClaim = $this->claims->changePrimary($identity, (string) $phone, $region);

        if ($owner instanceof Student || $owner instanceof Tenant) {
            $owner->setAttribute('phone', $phoneClaim->phone_e164);
        }
    }

    private function findProvenPersonIdentity(Model $owner): ?CanonicalIdentity
    {
        if (! ($owner instanceof Student || $owner instanceof Employee) || $owner->user_id === null) {
            return null;
        }

        $models = $owner instanceof Student ? [Employee::class] : [Student::class];
        $identityIds = [];

        foreach ($models as $modelClass) {
            $identityIds = [...$identityIds, ...$modelClass::query()
                ->where('user_id', $owner->user_id)
                ->whereNotNull('canonical_identity_id')
                ->pluck('canonical_identity_id')
                ->all()];
        }

        $identityIds = array_values(array_unique($identityIds));

        if (count($identityIds) > 1) {
            throw new PhoneClaimConflict('identity_not_backfilled');
        }

        return $identityIds === []
            ? null
            : CanonicalIdentity::query()->whereKey($identityIds[0])->first();
    }

    private function identityKindFor(Model $owner): CanonicalIdentityKind
    {
        return $owner instanceof Tenant || $owner instanceof HealthPartner
            ? CanonicalIdentityKind::Organization
            : CanonicalIdentityKind::Person;
    }
}
