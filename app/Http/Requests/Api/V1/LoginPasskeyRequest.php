<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class LoginPasskeyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'credential' => ['required', 'array'],
            'credential.id' => ['required', 'string'],
            'credential.rawId' => ['required', 'string'],
            'credential.type' => ['required', 'string'],
            'credential.response' => ['required', 'array'],
            'credential.response.clientDataJSON' => ['required', 'string'],
            'credential.response.authenticatorData' => ['required', 'string'],
            'credential.response.signature' => ['required', 'string'],
            'active_actor' => ['sometimes', 'nullable', 'string', 'max:30'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $payload = $this->input('credential') ?? $this->input('passkey');

        if (is_array($payload)) {
            $this->merge(['credential' => $payload]);

            return;
        }

        $json = $this->input('start_authentication_response');

        if (is_string($json)) {
            $this->merge(['credential' => json_decode($json, true) ?? []]);
        }
    }

    /** @return array<string, mixed> */
    public function credentialPayload(): array
    {
        /** @var array<string, mixed> $payload */
        $payload = $this->validated('credential');

        return $payload;
    }
}
