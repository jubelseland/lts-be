<?php

namespace App\Actions\Passkeys;

use App\Support\PasskeyCeremonyStore;
use Cose\Algorithms;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction as BaseAction;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Support\Serializer;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialParameters;

final class GeneratePasskeyRegisterOptionsAction extends BaseAction
{
    public function __construct(
        ?PasskeyCeremonyStore $ceremonies = null,
    ) {
        $this->ceremonies = $ceremonies ?? new PasskeyCeremonyStore;
    }

    private PasskeyCeremonyStore $ceremonies;

    public function execute(HasPasskeys $authenticatable, bool $asJson = true): string | PublicKeyCredentialCreationOptions
    {
        $options = new PublicKeyCredentialCreationOptions(
            rp: $this->relatedPartyEntity(),
            user: $this->generateUserEntity($authenticatable),
            challenge: $this->challenge(),
            pubKeyCredParams: [
                PublicKeyCredentialParameters::createPk(Algorithms::COSE_ALGORITHM_ES256),
                PublicKeyCredentialParameters::createPk(Algorithms::COSE_ALGORITHM_RS256),
            ],
            authenticatorSelection: $this->authenticatorSelection(),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
        );

        if (! $asJson) {
            return $options;
        }

        $optionsJson = Serializer::make()->toJson($options);

        $this->ceremonies->putRegistrationOptions($authenticatable->getPassKeyId(), $optionsJson);

        return $optionsJson;
    }

    public function authenticatorSelection(): AuthenticatorSelectionCriteria
    {
        return new AuthenticatorSelectionCriteria(
            AuthenticatorSelectionCriteria::AUTHENTICATOR_ATTACHMENT_PLATFORM,
            AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED,
        );
    }
}
