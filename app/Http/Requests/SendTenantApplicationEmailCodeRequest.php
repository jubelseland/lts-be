<?php

namespace App\Http\Requests;

use App\Support\EmailNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class SendTenantApplicationEmailCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'email' => StoreTenantApplicationRequest::emailRules(),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => EmailNormalizer::normalize($this->input('email'))]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...StoreTenantApplicationRequest::emailMessages(),
            'email.required' => 'Isi email narahubung terlebih dahulu.',
            'email.unique' => 'Email ini sudah dipakai pengajuan SSB yang sedang ditinjau atau sudah disetujui.',
        ];
    }
}
