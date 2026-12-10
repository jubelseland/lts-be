<?php

namespace App\Actions\Passkeys;

use Spatie\LaravelPasskeys\Actions\ConfigureCeremonyStepManagerFactoryAction as BaseAction;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;

final class ConfigureCeremonyStepManagerFactoryAction extends BaseAction
{
    public function execute(): CeremonyStepManagerFactory
    {
        $factory = parent::execute();
        $allowedOrigins = config('passkeys.allowed_origins', []);

        $factory->setAllowedOrigins(is_array($allowedOrigins) ? $allowedOrigins : []);

        return $factory;
    }
}
