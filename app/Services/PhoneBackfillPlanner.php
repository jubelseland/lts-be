<?php

namespace App\Services;

use App\Exceptions\PhoneNumberValidationException;

class PhoneBackfillPlanner
{
    public function __construct(private readonly PhoneNumberNormalizer $normalizer) {}

    /**
     * @param  list<array{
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
     * }>  $sources
     * @return array{
     *     summary: array<string, int>,
     *     classification_counts: array<string, int>,
     *     records: list<array{source_table: string, source_id: string, field: string, classification: string, masked_phone: ?string, reason: string, tenant_id: ?string, related_coach_profile_ids: list<string>}>
     * }
     */
    public function plan(array $sources): array
    {
        $classifications = [];
        $normalizedPhones = [];
        $reasons = [];
        $byPhone = [];
        $byIdentity = [];
        $byCanonicalIdentity = [];

        foreach ($sources as $index => $source) {
            if (in_array($source['source_table'], ['students', 'employees'], true)) {
                $byIdentity[$source['identity_key']][] = $index;
            }

            $phone = $source['raw_phone'];

            if ($phone === null || trim($phone) === '') {
                $classifications[$index] = 'NO_PHONE';
                $reasons[$index] = 'Tidak ada nomor telepon pada sumber ini.';

                continue;
            }

            try {
                $e164 = $this->normalizer->normalize($phone);
            } catch (PhoneNumberValidationException $exception) {
                $classifications[$index] = $exception->reason === 'region_required'
                    ? 'AMBIGUOUS_REGION'
                    : 'INVALID_PHONE';
                $reasons[$index] = $exception->reason;

                continue;
            }

            $normalizedPhones[$index] = $e164;
            $byPhone[$e164][] = $index;

            if ($source['canonical_identity_id'] !== null) {
                $byCanonicalIdentity[$source['canonical_identity_id']][] = $index;
            }

            if (! $source['ownership_clear']) {
                $classifications[$index] = 'NEEDS_MANUAL_REVIEW';
                $reasons[$index] = $source['ownership_note'];
            } else {
                $classifications[$index] = $source['canonical_identity_id'] !== null
                    ? 'READY_EXISTING_IDENTITY'
                    : 'READY_NEW_IDENTITY';
                $reasons[$index] = $source['canonical_identity_id'] !== null
                    ? 'Sumber sudah menunjuk ke identitas registry.'
                    : 'Nomor valid dan pemilik record dapat ditentukan dari record atau relasi repository.';
            }
        }

        $verifiedMirrorGroupCount = 0;

        foreach ($byIdentity as $indices) {
            $profileIndices = array_values(array_filter($indices, fn (int $index): bool => in_array(
                $sources[$index]['source_table'],
                ['students', 'employees'],
                true,
            )));
            $validProfileIndices = array_values(array_filter(
                $profileIndices,
                fn (int $index): bool => isset($normalizedPhones[$index]),
            ));

            if (count($profileIndices) < 2) {
                continue;
            }

            if ($validProfileIndices === []) {
                continue;
            }

            $existingIdentityIds = array_unique(array_filter(array_map(
                fn (int $index): ?string => $sources[$index]['canonical_identity_id'],
                $profileIndices,
            )));

            if (count($existingIdentityIds) !== 1 || count(array_filter(array_map(
                fn (int $index): ?string => $sources[$index]['canonical_identity_id'],
                $profileIndices,
            ))) !== count($profileIndices)) {
                foreach ($validProfileIndices as $index) {
                    $classifications[$index] = 'NEEDS_MANUAL_REVIEW';
                    $reasons[$index] = 'user_id lintas Student/Employee tidak dapat otomatis menyatukan profil karena alur repository mensyaratkan akun tanpa profil lawan.';
                }

                continue;
            }

            $profilePhones = array_unique(array_map(fn (int $index): string => $normalizedPhones[$index], $validProfileIndices));

            if (count($profilePhones) === 1) {
                $verifiedMirrorGroupCount++;

                foreach ($validProfileIndices as $index) {
                    $classifications[$index] = 'VERIFIED_MIRROR';
                    $reasons[$index] = 'Student/Employee terhubung melalui user_id yang sama dan nomor E.164 ekuivalen.';
                }
            } else {
                foreach ($validProfileIndices as $index) {
                    $classifications[$index] = 'NEEDS_MANUAL_REVIEW';
                    $reasons[$index] = 'Profil dengan user_id sama mempunyai nomor berbeda; penentuan nomor utama belum terbukti.';
                }
            }
        }

        foreach ($byCanonicalIdentity as $indices) {
            $profileIndices = array_values(array_filter($indices, fn (int $index): bool => in_array(
                $sources[$index]['source_table'],
                ['students', 'employees'],
                true,
            )));

            if (count($profileIndices) < 2) {
                continue;
            }

            if (collect($profileIndices)->every(fn (int $index): bool => $classifications[$index] === 'VERIFIED_MIRROR')) {
                continue;
            }

            $profilePhones = array_unique(array_map(fn (int $index): string => $normalizedPhones[$index], $profileIndices));

            if (count($profilePhones) === 1) {
                $verifiedMirrorGroupCount++;

                foreach ($profileIndices as $index) {
                    $classifications[$index] = 'VERIFIED_MIRROR';
                    $reasons[$index] = 'Student/Employee menunjuk ke canonical identity yang sama dan memiliki nomor E.164 sama.';
                }
            } else {
                foreach ($profileIndices as $index) {
                    $classifications[$index] = 'NEEDS_MANUAL_REVIEW';
                    $reasons[$index] = 'Profil dengan canonical identity yang sama mempunyai nomor berbeda.';
                }
            }
        }

        $duplicateConflictGroups = 0;

        foreach ($byPhone as $indices) {
            if (count($indices) < 2) {
                continue;
            }

            $identityKeys = array_unique(array_map(fn (int $index): string => $this->identityGroupKey($sources[$index]), $indices));

            if (count($identityKeys) === 1) {
                continue;
            }

            $duplicateConflictGroups++;

            foreach ($indices as $index) {
                $classifications[$index] = 'DUPLICATE_CONFLICT';
                $reasons[$index] = 'Nomor E.164 sama dimiliki oleh record dengan identitas berbeda; perlu resolusi manual.';
            }
        }

        $classificationCounts = array_fill_keys([
            'READY_NEW_IDENTITY',
            'READY_EXISTING_IDENTITY',
            'VERIFIED_MIRROR',
            'INVALID_PHONE',
            'AMBIGUOUS_REGION',
            'DUPLICATE_CONFLICT',
            'NEEDS_MANUAL_REVIEW',
            'NO_PHONE',
        ], 0);
        $records = [];
        $candidateIdentityKeys = [];
        $phoneRecordCount = 0;
        $validE164Count = count($normalizedPhones);
        $contactsNeedingClassification = 0;
        $readyCount = 0;
        $blockedCount = 0;

        foreach ($sources as $index => $source) {
            $classification = $classifications[$index];
            $classificationCounts[$classification]++;
            $hasPhone = $source['raw_phone'] !== null && trim($source['raw_phone']) !== '';
            $isReady = in_array($classification, ['READY_NEW_IDENTITY', 'READY_EXISTING_IDENTITY', 'VERIFIED_MIRROR'], true);

            if ($hasPhone) {
                $phoneRecordCount++;

                if (! $source['ownership_clear'] || $classification === 'NEEDS_MANUAL_REVIEW') {
                    $contactsNeedingClassification++;
                }

                if ($isReady) {
                    $readyCount++;
                } else {
                    $blockedCount++;
                }
            }

            if ($isReady) {
                $candidateIdentityKeys[$source['canonical_identity_id'] ?? $source['identity_key']] = true;
            }

            $records[] = [
                'source_table' => $source['source_table'],
                'source_id' => $source['source_id'],
                'field' => $source['field'],
                'classification' => $classification,
                'masked_phone' => $hasPhone
                    ? $this->mask($normalizedPhones[$index] ?? $source['raw_phone'])
                    : null,
                'reason' => $reasons[$index],
                'tenant_id' => $source['tenant_id'],
                'related_coach_profile_ids' => $source['related_coach_profile_ids'],
            ];
        }

        $summary = [
            'total_records_examined' => count($sources),
            'records_with_phone' => $phoneRecordCount,
            'valid_e164_values' => $validE164Count,
            'invalid_numbers' => $classificationCounts['INVALID_PHONE'],
            'ambiguous_region_numbers' => $classificationCounts['AMBIGUOUS_REGION'],
            'candidate_canonical_identities' => count($candidateIdentityKeys),
            'proven_mirrored_profile_groups' => $verifiedMirrorGroupCount,
            'duplicate_ownership_conflict_groups' => $duplicateConflictGroups,
            'contacts_requiring_manual_classification' => $contactsNeedingClassification,
            'records_ready_for_backfill' => $readyCount,
            'records_blocked_from_backfill' => $blockedCount,
        ];

        return [
            'summary' => $summary,
            'classification_counts' => $classificationCounts,
            'records' => $records,
        ];
    }

    private function mask(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $prefix = str_starts_with(trim($phone), '+') ? '+' : '';

        return $prefix . str_repeat('*', max(3, strlen($digits) - 4)) . substr($digits, -4);
    }

    /** @param array{identity_key: string, canonical_identity_id: ?string} $source */
    private function identityGroupKey(array $source): string
    {
        return $source['canonical_identity_id'] !== null
            ? 'canonical:' . $source['canonical_identity_id']
            : $source['identity_key'];
    }
}
