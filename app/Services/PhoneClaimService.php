<?php

namespace App\Services;

use App\Enums\PhoneClaimStatus;
use App\Exceptions\PhoneClaimConflict;
use App\Models\CanonicalIdentity;
use App\Models\IdentityPhone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class PhoneClaimService
{
    public function __construct(private readonly PhoneNumberNormalizer $normalizer) {}

    public function claim(CanonicalIdentity $identity, string $phone, ?string $region = null): IdentityPhone
    {
        return $this->storeClaim($identity, $phone, $region, PhoneClaimStatus::Active, true);
    }

    public function reserve(CanonicalIdentity $identity, string $phone, ?string $region = null): IdentityPhone
    {
        return $this->storeClaim($identity, $phone, $region, PhoneClaimStatus::Reserved, false);
    }

    public function changePrimary(CanonicalIdentity $identity, string $phone, ?string $region = null): IdentityPhone
    {
        $phoneE164 = $this->normalizer->normalize($phone, $region);
        $normalizedRegion = $this->normalizer->normalizeRegion($region);

        try {
            return DB::transaction(function () use ($identity, $phone, $phoneE164, $normalizedRegion): IdentityPhone {
                $lockedIdentity = CanonicalIdentity::query()
                    ->whereKey($identity->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $targetClaim = IdentityPhone::query()
                    ->where('phone_e164', $phoneE164)
                    ->lockForUpdate()
                    ->first();

                if ($targetClaim !== null) {
                    if ($targetClaim->canonical_identity_id !== $lockedIdentity->getKey()) {
                        throw new PhoneClaimConflict($targetClaim->getRawOriginal('claim_status') === PhoneClaimStatus::Released->value
                            ? 'historical_claim_requires_review'
                            : 'owned_by_another_identity');
                    }

                    if ($targetClaim->getRawOriginal('claim_status') === PhoneClaimStatus::Released->value) {
                        throw new PhoneClaimConflict('historical_claim_requires_review');
                    }

                    IdentityPhone::query()
                        ->where('canonical_identity_id', $lockedIdentity->getKey())
                        ->where('is_primary', true)
                        ->whereKeyNot($targetClaim->getKey())
                        ->update(['is_primary' => false]);

                    if (! $targetClaim->is_primary || $targetClaim->getRawOriginal('claim_status') !== PhoneClaimStatus::Active->value) {
                        $targetClaim->forceFill([
                            'claim_status' => PhoneClaimStatus::Active,
                            'is_primary' => true,
                        ])->save();
                    }

                    return $targetClaim->refresh();
                }

                IdentityPhone::query()
                    ->where('canonical_identity_id', $lockedIdentity->getKey())
                    ->where('is_primary', true)
                    ->whereIn('claim_status', [PhoneClaimStatus::Active->value, PhoneClaimStatus::Reserved->value])
                    ->update(['is_primary' => false]);

                return IdentityPhone::query()->create([
                    'canonical_identity_id' => $lockedIdentity->getKey(),
                    'phone_e164' => $phoneE164,
                    'original_input' => $phone,
                    'region' => $normalizedRegion,
                    'claim_status' => PhoneClaimStatus::Active,
                    'is_primary' => true,
                ]);
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            $targetClaim = IdentityPhone::query()->where('phone_e164', $phoneE164)->first();

            if ($targetClaim !== null && $targetClaim->canonical_identity_id === $identity->getKey()) {
                return $targetClaim;
            }

            throw new PhoneClaimConflict($targetClaim?->getRawOriginal('claim_status') === PhoneClaimStatus::Released->value
                ? 'historical_claim_requires_review'
                : 'owned_by_another_identity');
        }
    }

    private function storeClaim(
        CanonicalIdentity $identity,
        string $phone,
        ?string $region,
        PhoneClaimStatus $status,
        bool $isPrimary,
    ): IdentityPhone {
        $phoneE164 = $this->normalizer->normalize($phone, $region);
        $normalizedRegion = $this->normalizer->normalizeRegion($region);

        try {
            return DB::transaction(function () use ($identity, $phone, $phoneE164, $normalizedRegion, $status, $isPrimary): IdentityPhone {
                $lockedIdentity = CanonicalIdentity::query()
                    ->whereKey($identity->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $currentClaim = IdentityPhone::query()
                    ->where('phone_e164', $phoneE164)
                    ->whereIn('claim_status', [PhoneClaimStatus::Active->value, PhoneClaimStatus::Reserved->value])
                    ->lockForUpdate()
                    ->first();

                if ($currentClaim !== null) {
                    if ($currentClaim->canonical_identity_id !== $lockedIdentity->getKey()) {
                        throw new PhoneClaimConflict('owned_by_another_identity');
                    }

                    return $currentClaim;
                }

                $historicalClaimExists = IdentityPhone::query()
                    ->where('phone_e164', $phoneE164)
                    ->where('claim_status', PhoneClaimStatus::Released->value)
                    ->exists();

                if ($historicalClaimExists) {
                    throw new PhoneClaimConflict('historical_claim_requires_review');
                }

                if ($isPrimary && IdentityPhone::query()
                    ->where('canonical_identity_id', $lockedIdentity->getKey())
                    ->where('is_primary', true)
                    ->whereIn('claim_status', [PhoneClaimStatus::Active->value, PhoneClaimStatus::Reserved->value])
                    ->exists()) {
                    throw new PhoneClaimConflict('primary_claim_already_exists');
                }

                return IdentityPhone::query()->create([
                    'canonical_identity_id' => $lockedIdentity->getKey(),
                    'phone_e164' => $phoneE164,
                    'original_input' => $phone,
                    'region' => $normalizedRegion,
                    'claim_status' => $status,
                    'is_primary' => $isPrimary,
                ]);
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            $currentClaim = IdentityPhone::query()
                ->where('phone_e164', $phoneE164)
                ->whereIn('claim_status', [PhoneClaimStatus::Active->value, PhoneClaimStatus::Reserved->value])
                ->first();

            if ($currentClaim !== null && $currentClaim->canonical_identity_id === $identity->getKey()) {
                return $currentClaim;
            }

            throw new PhoneClaimConflict($currentClaim === null ? 'primary_claim_conflict' : 'owned_by_another_identity');
        }
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;

        return $sqlState === '23505'
            || str_contains(strtolower($exception->getMessage()), 'unique constraint');
    }
}
