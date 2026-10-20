<?php

namespace App\Actions\Passkeys;

use App\Models\User;
use App\Support\PasskeyCeremonyStore;
use Illuminate\Support\Str;
use Spatie\LaravelPasskeys\Models\Passkey;
use Spatie\LaravelPasskeys\Support\Serializer;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialRequestOptions;

final class GeneratePasskeyAuthenticationOptionsAction
{
    public function __construct(
        ?PasskeyCeremonyStore $ceremonies = null,
    ) {
        $this->ceremonies = $ceremonies ?? new PasskeyCeremonyStore;
    }

    private PasskeyCeremonyStore $ceremonies;

    public function execute(?User $user = null): string
    {
        $allowCredentials = $user?->passkeys->map(
            fn (Passkey $passkey): PublicKeyCredentialDescriptor => PublicKeyCredentialDescriptor::create(
                PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                $passkey->data->publicKeyCredentialId,
            ),
        )->all() ?? [];

        $options = new PublicKeyCredentialRequestOptions(
            challenge: Str::random(),
            rpId: config('passkeys.relying_party.id'),
            allowCredentials: $allowCredentials,
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
        );
        $optionsJson = Serializer::make()->toJson($options);

        $this->ceremonies->putAuthenticationOptions($optionsJson);

        return $optionsJson;
    }
}
