<?php

namespace App\Http\Requests;

use App\Support\EmailNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class VerifyTenantApplicationEmailCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:150'],
            'otp' => ['required', 'digits:6'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => EmailNormalizer::normalize($this->input('email')),
            'otp' => is_string($this->input('otp')) ? trim($this->input('otp')) : $this->input('otp'),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.required' => 'Isi email narahubung terlebih dahulu.',
            'email.email' => 'Email tidak valid.',
            'otp.required' => 'Masukkan kode verifikasi dari email.',
            'otp.digits' => 'Kode verifikasi terdiri dari 6 angka.',
        ];
    }
}
