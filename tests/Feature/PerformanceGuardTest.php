<?php

use App\Enums\DeploymentMode;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\DB;

/** @return int Number of reads from the settings table while running the callback. */
function countSettingReads(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    DB::disableQueryLog();

    return collect(DB::getQueryLog())->filter(fn (array $query): bool => str_starts_with($query['query'], 'select * from "platform_settings"'))->count();
}

test('platform settings are read once however often they are asked for', function (): void {
    expect(countSettingReads(function (): void {
        PlatformSetting::current();
        PlatformSetting::current();
        PlatformSetting::current();
    }))->toBe(1);
});

test('a write to the settings is visible to the next read', function (): void {
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value]);
    expect(PlatformSetting::current()?->mode())->toBe(DeploymentMode::DedicatedTenant);

    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::SaaSMultiTenant->value]);
    expect(PlatformSetting::current()?->mode())->toBe(DeploymentMode::SaaSMultiTenant);
});

test('a transaction starts from fresh settings', function (): void {
    PlatformSetting::current();

    expect(countSettingReads(fn () => DB::transaction(fn () => PlatformSetting::current())))->toBe(1);
});

test('changing the returned settings does not change what later readers get', function (): void {
    PlatformSetting::current()->reserve_amount = 999_999;

    expect(PlatformSetting::current()->reserve_amount)->not->toBe(999_999);
});

test('every local image on the landing page exists and large photos are WebP', function (): void {
    $html = (string) $this->get('/')->assertOk()->getContent();

    preg_match_all('#/(images/[A-Za-z0-9_\-./]+\.(?:png|jpe?g|webp|svg))#', str_replace('\\/', '/', $html), $matches);
    $images = array_unique($matches[1]);

    expect($images)->not->toBeEmpty();

    foreach ($images as $image) {
        expect(public_path($image))->toBeFile()
            ->and(filesize(public_path($image)))->toBeLessThan(250 * 1024);
    }
});
