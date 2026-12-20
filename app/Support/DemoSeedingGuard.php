<?php

namespace App\Support;

use RuntimeException;

/**
 * Decides where demo seeders may run and which password the demo accounts receive.
 *
 * Production always refuses. Staging runs demo seeders only with SEED_DEMO_DATA=true
 * and with explicit secrets, so no publicly reachable environment gets a default password.
 */
final class DemoSeedingGuard
{
    public const MINIMUM_PASSWORD_LENGTH = 12;

    private const DEFAULT_LOCAL_PASSWORD = 'password';

    /**
     * @param  list<string>  $environments  Environments that may always seed demo data.
     */
    public static function isAllowed(array $environments = ['local', 'testing']): bool
    {
        if (app()->environment('production')) {
            return false;
        }

        return app()->environment($environments) || self::isStagingOptIn();
    }

    /**
     * @param  list<string>  $environments
     */
    public static function assertAllowed(string $seeder, array $environments = ['local', 'testing']): void
    {
        if (! self::isAllowed($environments)) {
            throw new RuntimeException("{$seeder} may only run in [" . implode(', ', $environments) . '] or on staging with SEED_DEMO_DATA=true.');
        }
    }

    public static function isStagingOptIn(): bool
    {
        return app()->environment('staging') && (bool) config('demo.seed_enabled');
    }

    public static function assertCredentialsConfigured(): void
    {
        foreach (['lts_password', 'ssb_admin_password'] as $key) {
            self::password($key);
        }
    }

    public static function password(string $key): string
    {
        $configured = config("demo.{$key}");
        $configured = is_string($configured) ? $configured : '';

        if (! self::isStagingOptIn()) {
            return $configured !== '' ? $configured : self::DEFAULT_LOCAL_PASSWORD;
        }

        if (strlen($configured) < self::MINIMUM_PASSWORD_LENGTH || $configured === self::DEFAULT_LOCAL_PASSWORD) {
            $variable = 'SEED_DEMO_' . strtoupper(substr($key, 0, -strlen('_password'))) . '_PASSWORD';

            throw new RuntimeException("Set {$variable} to a secret of at least " . self::MINIMUM_PASSWORD_LENGTH . ' characters before seeding demo data on staging.');
        }

        return $configured;
    }
}
