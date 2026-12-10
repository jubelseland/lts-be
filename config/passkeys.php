<?php

use App\Actions\Passkeys\ConfigureCeremonyStepManagerFactoryAction as AppConfigureCeremonyStepManagerFactoryAction;
use App\Actions\Passkeys\GeneratePasskeyAuthenticationOptionsAction as AppGeneratePasskeyAuthenticationOptionsAction;
use App\Actions\Passkeys\GeneratePasskeyRegisterOptionsAction as AppGeneratePasskeyRegisterOptionsAction;
use App\Models\User;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;

return [
    'enabled' => (bool) env('PASSKEYS_ENABLED', true),

    'ceremony_ttl' => (int) env('PASSKEYS_CEREMONY_TTL', 5),

    'allowed_origins' => array_values(array_filter(array_map(
        static fn (string $origin): string => trim($origin),
        explode(',', (string) (env('WEBAUTHN_ALLOWED_ORIGINS') ?: env('PWA_ORIGIN', config('app.url')))),
    ))),

    /*
     * After a successful authentication attempt using a passkey
     * we'll redirect to this URL.
     */
    'redirect_to_after_login' => '/dashboard',

    /*
     * These class are responsible for performing core tasks regarding passkeys.
     * You can customize them by creating a class that extends the default, and
     * by specifying your custom class name here.
     */
    'actions' => [
        'generate_passkey_register_options' => AppGeneratePasskeyRegisterOptionsAction::class,
        'store_passkey' => StorePasskeyAction::class,
        'generate_passkey_authentication_options' => AppGeneratePasskeyAuthenticationOptionsAction::class,
        'find_passkey' => FindPasskeyToAuthenticateAction::class,
        'configure_ceremony_step_manager_factory' => AppConfigureCeremonyStepManagerFactoryAction::class,
    ],

    /*
     * These properties will be used to generate the passkey.
     */
    'relying_party' => [
        'name' => env('WEBAUTHN_RP_NAME', 'Binna Banua FC'),
        'id' => env('WEBAUTHN_RP_ID') ?: parse_url(
            (string) (env('PWA_ORIGIN') ?: config('app.url')),
            PHP_URL_HOST,
        ),
        'icon' => null,
    ],

    /*
     * The models used by the package.
     *
     * You can override this by specifying your own models
     */
    'models' => [
        'passkey' => Passkey::class,
        'authenticatable' => env('AUTH_MODEL', User::class),
    ],
];
