<?php

use Illuminate\Support\Str;

test('the runtime image publishes Filament and plugin assets', function (): void {
    $dockerfile = file_get_contents(base_path('Dockerfile'));
    $runtimeDockerfile = Str::after($dockerfile, 'FROM php-base AS runtime');

    $packageDiscoveryPosition = strpos($runtimeDockerfile, 'php artisan package:discover --ansi');
    $assetPublishingPosition = strpos($runtimeDockerfile, 'php artisan filament:assets --no-interaction');

    expect($packageDiscoveryPosition)->not->toBeFalse()
        ->and($assetPublishingPosition)->not->toBeFalse()
        ->and($assetPublishingPosition)->toBeGreaterThan($packageDiscoveryPosition)
        ->and($runtimeDockerfile)->toContain('/app/public/build')
        ->and($runtimeDockerfile)->toContain('./public/build');
});

test('the runtime image does not require Node or npm', function (): void {
    $dockerfile = file_get_contents(base_path('Dockerfile'));
    $runtimeDockerfile = Str::after($dockerfile, 'FROM php-base AS runtime');

    expect($runtimeDockerfile)
        ->not->toContain('node:')
        ->not->toContain('npm ')
        ->not->toContain('npm\n');
});
