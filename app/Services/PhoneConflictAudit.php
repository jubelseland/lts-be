<?php

namespace App\Services;

use App\Exceptions\PhoneNumberValidationException;

final class PhoneConflictAudit
{
    public function __construct(private readonly PhoneNumberNormalizer $normalizer) {}

    /**
     * @param  list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: string, identity_key: string, ownership_confidence: 'confirmed'|'review'}>  $sources
     * @return array{
     *     nonempty: int,
     *     normalized: int,
     *     invalid: int,
     *     ambiguous_region: int,
     *     invalid_sources: list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, reason: string}>,
     *     ambiguous_region_sources: list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, reason: string}>,
     *     equivalent_format_groups: int,
     *     possible_cross_table_collisions: int,
     *     possible_cross_tenant_collisions: int,
     *     confirmed_identity_mirror_groups: int,
     *     needs_review_ownership_groups: int,
     *     confirmed_identity_mirror_details: list<array{
     *         phone: string,
     *         sources: list<array{source_table: string, source_id: string, field: string, tenant_id: ?string}>
     *     }>,
     *     collision_groups: list<array{
     *         phone: string,
     *         classification: string,
     *         sources: list<array{source_table: string, source_id: string, field: string, tenant_id: ?string}>
     *     }>
     * }
     */
    public function audit(array $sources, ?string $region = null): array
    {
        $nonempty = 0;
        $normalized = 0;
        $invalid = 0;
        $ambiguousRegion = 0;
        $invalidSources = [];
        $ambiguousRegionSources = [];
        $groups = [];

        foreach ($sources as $source) {
            $rawPhone = trim($source['raw_phone']);

            if ($rawPhone === '') {
                continue;
            }

            $nonempty++;

            try {
                $e164 = $this->normalizer->normalize($rawPhone, $region);
            } catch (PhoneNumberValidationException $exception) {
                if ($exception->reason === 'region_required') {
                    $ambiguousRegion++;
                    $ambiguousRegionSources[] = $this->sourceErrorLocation($source, $exception->reason);
                } else {
                    $invalid++;
                    $invalidSources[] = $this->sourceErrorLocation($source, $exception->reason);
                }

                continue;
            }

            $normalized++;
            $groups[$e164][] = $source + ['raw_phone' => $rawPhone];
        }

        $equivalentFormatGroups = 0;
        $crossTableCollisions = 0;
        $crossTenantCollisions = 0;
        $identityMirrorGroups = 0;
        $needsReviewGroups = 0;
        $identityMirrorDetails = [];
        $collisionDetails = [];

        foreach ($groups as $e164 => $records) {
            if (count($records) < 2) {
                continue;
            }

            $rawRepresentations = array_unique(array_column($records, 'raw_phone'));

            if (count($rawRepresentations) > 1) {
                $equivalentFormatGroups++;
            }

            $identityKeys = array_unique(array_column($records, 'identity_key'));
            $isConfirmedMirror = count($identityKeys) === 1
                && collect($records)->every(fn (array $record): bool => $record['ownership_confidence'] === 'confirmed');

            if ($isConfirmedMirror) {
                $identityMirrorGroups++;
                $identityMirrorDetails[] = [
                    'phone' => $this->mask($e164),
                    'sources' => array_map(fn (array $record): array => $this->sourceLocation($record), $records),
                ];

                continue;
            }

            $sourceTables = array_unique(array_column($records, 'source_table'));
            $tenantIds = array_unique(array_filter(array_column($records, 'tenant_id')));

            if (count($sourceTables) > 1) {
                $crossTableCollisions++;
            }

            if (count($tenantIds) > 1) {
                $crossTenantCollisions++;
            }

            $needsReview = collect($records)->contains(fn (array $record): bool => $record['ownership_confidence'] === 'review');

            if ($needsReview) {
                $needsReviewGroups++;
            }

            $collisionDetails[] = [
                'phone' => $this->mask($e164),
                'classification' => $needsReview ? 'NEEDS_REVIEW' : 'POSSIBLE_CONFLICT',
                'sources' => array_map(static fn (array $record): array => [
                    'source_table' => $record['source_table'],
                    'source_id' => $record['source_id'],
                    'field' => $record['field'],
                    'tenant_id' => $record['tenant_id'],
                ], $records),
            ];
        }

        return [
            'nonempty' => $nonempty,
            'normalized' => $normalized,
            'invalid' => $invalid,
            'ambiguous_region' => $ambiguousRegion,
            'invalid_sources' => $invalidSources,
            'ambiguous_region_sources' => $ambiguousRegionSources,
            'equivalent_format_groups' => $equivalentFormatGroups,
            'possible_cross_table_collisions' => $crossTableCollisions,
            'possible_cross_tenant_collisions' => $crossTenantCollisions,
            'confirmed_identity_mirror_groups' => $identityMirrorGroups,
            'needs_review_ownership_groups' => $needsReviewGroups,
            'confirmed_identity_mirror_details' => $identityMirrorDetails,
            'collision_groups' => $collisionDetails,
        ];
    }

    /**
     * @param  array{source_table: string, source_id: string, field: string, tenant_id: ?string}  $source
     * @return array{source_table: string, source_id: string, field: string, tenant_id: ?string}
     */
    private function sourceLocation(array $source): array
    {
        return [
            'source_table' => $source['source_table'],
            'source_id' => $source['source_id'],
            'field' => $source['field'],
            'tenant_id' => $source['tenant_id'],
        ];
    }

    /**
     * @param  array{source_table: string, source_id: string, field: string, tenant_id: ?string}  $source
     * @return array{source_table: string, source_id: string, field: string, tenant_id: ?string, reason: string}
     */
    private function sourceErrorLocation(array $source, string $reason): array
    {
        return $this->sourceLocation($source) + ['reason' => $reason];
    }

    private function mask(string $e164): string
    {
        $digits = preg_replace('/\D+/', '', $e164) ?? '';
        $visibleSuffix = substr($digits, -4);
        $maskedLength = max(3, strlen($digits) - strlen($visibleSuffix));

        return '+' . str_repeat('•', $maskedLength) . $visibleSuffix;
    }
}
