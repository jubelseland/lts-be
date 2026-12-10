<?php

use App\Models\Tenant;
use App\Services\PhoneBackfillPlanner;
use App\Services\PhoneBackfillSourceReader;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['phone_registry.writes_enabled' => false]);
});

it('runs the read-only backfill preview without creating registry or finance rows', function (): void {
    $before = [
        'identities' => DB::table('canonical_identities')->count(),
        'phones' => DB::table('identity_phones')->count(),
        'finance_bills' => DB::table('finance_bills')->count(),
        'finance_attempts' => DB::table('finance_payment_attempts')->count(),
        'finance_payments' => DB::table('finance_payments')->count(),
    ];

    expect(Artisan::call('phones:preview-backfill'))->toBe(0);

    $after = [
        'identities' => DB::table('canonical_identities')->count(),
        'phones' => DB::table('identity_phones')->count(),
        'finance_bills' => DB::table('finance_bills')->count(),
        'finance_attempts' => DB::table('finance_payment_attempts')->count(),
        'finance_payments' => DB::table('finance_payments')->count(),
    ];

    expect($after)->toBe($before);
});

it('reads tenant organization and admin contact phones as distinct owners and reports conflicts', function (): void {
    $tenant = Tenant::factory()->create([
        'phone' => '+6281234567890',
        'admin_contacts' => [
            ['name' => 'Finance', 'number' => '+62 812 3456 7890'],
        ],
    ]);

    $sources = collect(app(PhoneBackfillSourceReader::class)->read())
        ->where('source_table', 'tenants')
        ->where('source_id', (string) $tenant->id)
        ->values();
    $tenantPhone = $sources->firstWhere('field', 'phone');
    $adminPhone = $sources->firstWhere('field', 'admin_contacts[0].number');
    $plan = app(PhoneBackfillPlanner::class)->plan($sources->all());

    expect($tenantPhone['ownership_clear'])->toBeTrue()
        ->and($tenantPhone['identity_key'])->not->toBe($adminPhone['identity_key'])
        ->and(array_key_exists('contact_mirror_key', $tenantPhone))->toBeFalse()
        ->and(collect($plan['records'])->pluck('classification')->all())
        ->toBe(['DUPLICATE_CONFLICT', 'DUPLICATE_CONFLICT'])
        ->and($plan['summary']['duplicate_ownership_conflict_groups'])->toBe(1);
});
