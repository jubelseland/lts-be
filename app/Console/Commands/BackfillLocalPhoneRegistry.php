<?php

namespace App\Console\Commands;

use App\Enums\CanonicalIdentityKind;
use App\Exceptions\PhoneClaimConflict;
use App\Exceptions\PhoneNumberValidationException;
use App\Models\CanonicalIdentity;
use App\Services\PhoneBackfillPlanner;
use App\Services\PhoneBackfillSourceReader;
use App\Services\PhoneClaimService;
use App\Services\PhoneNumberNormalizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

#[Signature('phones:backfill-local {--apply : Terapkan backfill pada database SSB lokal yang sudah diverifikasi} {--confirm-database= : Nama database lokal yang dikonfirmasi secara eksplisit} {--region-record=* : Override region terscope dalam format tabel#UUID#field=ID} {--writers-paused : Konfirmasi seluruh penulis telepon lokal sedang dihentikan}')]
#[Description('Preview atau backfill registry telepon pada database PostgreSQL lokal SSB yang terverifikasi')]
final class BackfillLocalPhoneRegistry extends Command
{
    public function handle(
        PhoneBackfillSourceReader $sourceReader,
        PhoneBackfillPlanner $planner,
        PhoneNumberNormalizer $normalizer,
        PhoneClaimService $claims,
    ): int {
        $guardFailure = $this->localTargetFailure();

        if ($guardFailure !== null) {
            $this->error($guardFailure);

            return self::FAILURE;
        }

        if ($this->option('apply')
            && ($this->option('confirm-database') !== 'ssb' || ! $this->option('writers-paused'))) {
            $this->error('Apply memerlukan --confirm-database=ssb dan --writers-paused.');

            return self::FAILURE;
        }

        try {
            $sources = $sourceReader->read();
            $regionOverrides = $this->regionOverrides($sources, $normalizer);
            $planningSources = $this->sourcesForPlanning($sources, $regionOverrides, $normalizer);
            $plan = $planner->plan($planningSources);
        } catch (PhoneNumberValidationException | PhoneClaimConflict $exception) {
            $this->error('Preflight backfill ditolak: ' . $this->safeReason($exception));

            return self::FAILURE;
        } catch (QueryException) {
            $this->error('Preflight tidak dapat membaca sumber registry; tidak ada data yang diubah.');

            return self::FAILURE;
        }

        $this->printPlan($plan);

        if (! $this->option('apply')) {
            $this->comment('DRY RUN: tidak ada identitas, klaim, mapping, atau nilai telepon yang diubah.');

            return $this->hasBlockedPhoneSources($sources, $plan) ? self::FAILURE : self::SUCCESS;
        }

        if ($this->hasBlockedPhoneSources($sources, $plan)) {
            $this->error('Apply dibatalkan karena masih ada sumber telepon yang invalid, ambigu, konflik, atau perlu review.');

            return self::FAILURE;
        }

        try {
            $result = DB::transaction(function () use ($sourceReader, $planner, $normalizer, $claims, $regionOverrides, $sources): array {
                $freshSources = $sourceReader->read();
                $this->assertSourceSetUnchanged($sources, $freshSources);
                $freshPlan = $planner->plan($this->sourcesForPlanning($freshSources, $regionOverrides, $normalizer));

                if ($this->hasBlockedPhoneSources($freshSources, $freshPlan)) {
                    throw new PhoneClaimConflict('preflight_changed');
                }

                return $this->applySources($freshSources, $freshPlan, $regionOverrides, $normalizer, $claims);
            }, 3);
        } catch (PhoneNumberValidationException | PhoneClaimConflict $exception) {
            $this->error('Backfill dibatalkan dan transaksi di-rollback: ' . $this->safeReason($exception));

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Backfill gagal dan transaksi di-rollback. Periksa log lokal tanpa menampilkan data telepon.');

            return self::FAILURE;
        }

        $this->info('Backfill selesai dan tervalidasi dalam satu transaksi.');
        $this->line('Identitas registry dibuat: ' . $result['identities_created']);
        $this->line('Klaim registry baru: ' . $result['claims_created']);
        $this->line('Referensi owner ditautkan: ' . $result['owners_linked']);
        $this->line('Mapping kontak admin dibuat: ' . $result['contacts_mapped']);
        $this->line('Sumber telepon valid terpetakan: ' . $result['sources_mapped']);

        return self::SUCCESS;
    }

    private function localTargetFailure(): ?string
    {
        $connection = DB::connection();
        $host = strtolower((string) $connection->getConfig('host'));
        $port = (string) $connection->getConfig('port');
        $database = (string) $connection->getDatabaseName();

        if (config('app.env') !== 'local'
            || $connection->getDriverName() !== 'pgsql'
            || ! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
            || $port !== '5432'
            || $database !== 'ssb') {
            return 'Command hanya berjalan pada APP_ENV=local dengan PostgreSQL 127.0.0.1:5432 dan database ssb.';
        }

        return null;
    }

    /** @param list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: ?string, identity_key: string, ownership_clear: bool, ownership_note: string, canonical_identity_id: ?string, related_coach_profile_ids: list<string>}> $sources
     * @return array<string, string>
     */
    private function regionOverrides(array $sources, PhoneNumberNormalizer $normalizer): array
    {
        $availableSources = [];

        foreach ($sources as $source) {
            $availableSources[$this->sourceKey($source)] = $source;
        }

        $overrides = [];

        foreach ($this->option('region-record') as $entry) {
            if (! is_string($entry) || preg_match('/^([a-z_]+)#([0-9a-f-]{36})#([a-z0-9_\[\].]+)=([a-z]{2})$/i', $entry, $matches) !== 1) {
                throw new PhoneNumberValidationException('invalid_region_scope');
            }

            $key = strtolower($matches[1]) . '#' . strtolower($matches[2]) . '#' . $matches[3];
            $region = $normalizer->normalizeRegion($matches[4]);

            if ($region !== 'ID' || ! isset($availableSources[$key]) || $availableSources[$key]['raw_phone'] === null) {
                throw new PhoneNumberValidationException('invalid_region_scope');
            }

            $overrides[$key] = $region;
        }

        return $overrides;
    }

    /** @param list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: ?string, identity_key: string, ownership_clear: bool, ownership_note: string, canonical_identity_id: ?string, related_coach_profile_ids: list<string>}> $sources
     * @param  array<string, string>  $regionOverrides
     * @return list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: ?string, identity_key: string, ownership_clear: bool, ownership_note: string, canonical_identity_id: ?string, related_coach_profile_ids: list<string>}>
     */
    private function sourcesForPlanning(array $sources, array $regionOverrides, PhoneNumberNormalizer $normalizer): array
    {
        foreach ($sources as &$source) {
            $region = $regionOverrides[$this->sourceKey($source)] ?? null;

            if ($source['raw_phone'] !== null && $region !== null) {
                $source['raw_phone'] = $normalizer->normalize($source['raw_phone'], $region);
            }
        }

        unset($source);

        return $sources;
    }

    /** @param list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: ?string, identity_key: string, ownership_clear: bool, ownership_note: string, canonical_identity_id: ?string, related_coach_profile_ids: list<string>}> $before
     * @param  list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: ?string, identity_key: string, ownership_clear: bool, ownership_note: string, canonical_identity_id: ?string, related_coach_profile_ids: list<string>}>  $after
     */
    private function assertSourceSetUnchanged(array $before, array $after): void
    {
        $fingerprint = fn (array $sources): array => array_map(
            static fn (array $source): array => [
                strtolower($source['source_table']),
                strtolower($source['source_id']),
                $source['field'],
                $source['tenant_id'],
                $source['raw_phone'],
                $source['identity_key'],
                $source['ownership_clear'],
                $source['canonical_identity_id'],
            ],
            $sources,
        );

        if ($fingerprint($before) !== $fingerprint($after)) {
            throw new PhoneClaimConflict('preflight_changed');
        }
    }

    /** @param list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: ?string, identity_key: string, ownership_clear: bool, ownership_note: string, canonical_identity_id: ?string, related_coach_profile_ids: list<string>}> $sources
     * @param  array<string, string>  $regionOverrides
     * @param  array{records: list<array{source_table: string, source_id: string, field: string, classification: string}>}  $plan
     * @return array{identities_created: int, claims_created: int, owners_linked: int, contacts_mapped: int, sources_mapped: int}
     */
    private function applySources(
        array $sources,
        array $plan,
        array $regionOverrides,
        PhoneNumberNormalizer $normalizer,
        PhoneClaimService $claims,
    ): array {
        $classes = [];

        foreach ($plan['records'] as $record) {
            $classes[$record['source_table'] . '#' . $record['source_id'] . '#' . $record['field']] = $record['classification'];
        }

        $beforeIdentityCount = CanonicalIdentity::query()->count();
        $beforeClaimCount = DB::table('identity_phones')->count();
        $beforeContactCount = DB::table('tenant_admin_contact_phones')->count();
        /** @var array<string, CanonicalIdentity> $identityByProvenOwner */
        $identityByProvenOwner = [];
        $ownersLinked = 0;
        $contactsMapped = 0;
        $sourcesMapped = 0;

        foreach ($sources as $source) {
            if ($source['raw_phone'] === null) {
                continue;
            }

            $sourceKey = $this->sourceKey($source);
            $classification = $classes[$sourceKey] ?? null;

            if (! in_array($classification, ['READY_NEW_IDENTITY', 'READY_EXISTING_IDENTITY', 'VERIFIED_MIRROR'], true)) {
                throw new PhoneClaimConflict('preflight_changed');
            }

            $region = $regionOverrides[$sourceKey] ?? null;
            $phoneE164 = $normalizer->normalize($source['raw_phone'], $region);
            $identity = $classification === 'VERIFIED_MIRROR' && isset($identityByProvenOwner[$source['identity_key']])
                ? $identityByProvenOwner[$source['identity_key']]
                : $this->resolveIdentity($source);

            if ($classification === 'VERIFIED_MIRROR') {
                $identityByProvenOwner[$source['identity_key']] = $identity;
            }
            $claims->changePrimary($identity, $source['raw_phone'], $region);

            if ($source['source_table'] === 'tenants' && $source['field'] === 'phone') {
                $ownersLinked += DB::table('tenants')->where('id', $source['source_id'])
                    ->whereNull('canonical_identity_id')
                    ->update(['canonical_identity_id' => $identity->getKey()]);
            } elseif (str_starts_with($source['field'], 'admin_contacts[')) {
                $contactId = $this->contactIdFromIdentityKey($source['identity_key']);
                $existing = DB::table('tenant_admin_contact_phones')->where('contact_id', $contactId)->lockForUpdate()->first();

                if ($existing === null) {
                    DB::table('tenant_admin_contact_phones')->insert([
                        'contact_id' => $contactId,
                        'tenant_id' => $source['source_id'],
                        'canonical_identity_id' => $identity->getKey(),
                        'phone_e164' => $phoneE164,
                        'removed_at' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    if ((string) $existing->tenant_id !== (string) $source['source_id']
                        || (string) $existing->canonical_identity_id !== (string) $identity->getKey()) {
                        throw new PhoneClaimConflict('identity_not_backfilled');
                    }

                    DB::table('tenant_admin_contact_phones')->where('contact_id', $contactId)->update([
                        'phone_e164' => $phoneE164,
                        'removed_at' => null,
                        'updated_at' => now(),
                    ]);
                }

                $contactsMapped++;
            } else {
                $ownersLinked += DB::table($source['source_table'])->where('id', $source['source_id'])
                    ->whereNull('canonical_identity_id')
                    ->update(['canonical_identity_id' => $identity->getKey()]);
            }

            $sourcesMapped++;
        }

        $this->assertMappedSources($sources, $regionOverrides, $normalizer);

        return [
            'identities_created' => CanonicalIdentity::query()->count() - $beforeIdentityCount,
            'claims_created' => DB::table('identity_phones')->count() - $beforeClaimCount,
            'owners_linked' => $ownersLinked,
            'contacts_mapped' => DB::table('tenant_admin_contact_phones')->count() - $beforeContactCount,
            'sources_mapped' => $sourcesMapped,
        ];
    }

    /** @param array<string, mixed> $source */
    private function resolveIdentity(array $source): CanonicalIdentity
    {
        $identityId = $source['canonical_identity_id'];

        if ($identityId !== null) {
            $identity = CanonicalIdentity::query()->find($identityId);

            if (! $identity instanceof CanonicalIdentity) {
                throw new PhoneClaimConflict('identity_not_backfilled');
            }

            return $identity;
        }

        return CanonicalIdentity::query()->create([
            'identity_kind' => $this->identityKindForSource($source),
        ]);
    }

    /** @param array<string, mixed> $source */
    private function identityKindForSource(array $source): CanonicalIdentityKind
    {
        return in_array($source['source_table'], ['tenants', 'health_partners'], true)
            && ! str_starts_with($source['field'], 'admin_contacts[')
            ? CanonicalIdentityKind::Organization
            : CanonicalIdentityKind::Person;
    }

    private function contactIdFromIdentityKey(string $identityKey): string
    {
        $contactId = Str::after($identityKey, 'tenant-contact-id:');

        if ($contactId === $identityKey || ! Str::isUuid($contactId)) {
            throw new PhoneClaimConflict('identity_not_backfilled');
        }

        return strtolower($contactId);
    }

    /** @param list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: ?string, identity_key: string, ownership_clear: bool, ownership_note: string, canonical_identity_id: ?string, related_coach_profile_ids: list<string>}> $sources
     * @param  array<string, string>  $regionOverrides
     */
    private function assertMappedSources(array $sources, array $regionOverrides, PhoneNumberNormalizer $normalizer): void
    {
        foreach ($sources as $source) {
            if ($source['raw_phone'] === null) {
                continue;
            }

            $identityId = str_starts_with($source['field'], 'admin_contacts[')
                ? DB::table('tenant_admin_contact_phones')->where('contact_id', $this->contactIdFromIdentityKey($source['identity_key']))->value('canonical_identity_id')
                : DB::table($source['source_table'])->where('id', $source['source_id'])->value('canonical_identity_id');
            $region = $regionOverrides[$this->sourceKey($source)] ?? null;
            $phoneE164 = $normalizer->normalize($source['raw_phone'], $region);

            if ($identityId === null || ! DB::table('identity_phones')
                ->where('canonical_identity_id', $identityId)
                ->where('phone_e164', $phoneE164)
                ->where('is_primary', true)
                ->whereIn('claim_status', ['active', 'reserved'])
                ->exists()) {
                throw new PhoneClaimConflict('preflight_changed');
            }
        }
    }

    /** @param list<array{source_table: string, source_id: string, field: string, tenant_id: ?string, raw_phone: ?string, identity_key: string, ownership_clear: bool, ownership_note: string, canonical_identity_id: ?string, related_coach_profile_ids: list<string>}> $sources
     * @param  array<string, mixed>  $plan
     */
    private function hasBlockedPhoneSources(array $sources, array $plan): bool
    {
        $phoneKeys = [];

        foreach ($sources as $source) {
            if ($source['raw_phone'] !== null) {
                $phoneKeys[$this->sourceKey($source)] = true;
            }
        }

        foreach ($plan['records'] as $record) {
            $key = $record['source_table'] . '#' . $record['source_id'] . '#' . $record['field'];

            if (isset($phoneKeys[$key]) && ! in_array($record['classification'], ['READY_NEW_IDENTITY', 'READY_EXISTING_IDENTITY', 'VERIFIED_MIRROR'], true)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $source */
    private function sourceKey(array $source): string
    {
        return strtolower($source['source_table'] . '#' . $source['source_id'] . '#' . $source['field']);
    }

    /** @param array<string, mixed> $plan */
    private function printPlan(array $plan): void
    {
        $this->info('Backfill registry telepon lokal' . ($this->option('apply') ? ' (APPLY)' : ' (DRY RUN)'));
        foreach ($plan['summary'] as $name => $count) {
            $this->line($name . ': ' . $count);
        }

        foreach ($plan['classification_counts'] as $classification => $count) {
            $this->line($classification . ': ' . $count);
        }
    }

    private function safeReason(Throwable $exception): string
    {
        if ($exception instanceof PhoneNumberValidationException) {
            return $exception->reason === 'invalid_region_scope'
                ? 'region override harus ID dan terikat ke record tabel#UUID#field yang ada.'
                : 'format nomor atau region tidak dapat divalidasi.';
        }

        if (! $exception instanceof PhoneClaimConflict) {
            return 'identitas atau klaim tidak konsisten; tidak ada perubahan yang disimpan.';
        }

        return match ($exception->reason) {
            'preflight_changed' => 'sumber berubah sejak preview atau coverage registry tidak cocok.',
            'owned_by_another_identity' => 'terdapat konflik ownership telepon.',
            'historical_claim_requires_review' => 'nomor memiliki klaim historis yang harus ditinjau.',
            default => 'identitas atau klaim tidak konsisten; tidak ada perubahan yang disimpan.',
        };
    }
}
