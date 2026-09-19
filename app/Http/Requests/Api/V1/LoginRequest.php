<?php

namespace App\Http\Requests\Api\V1;

use App\Support\EmailNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class LoginRequest extends FormRequest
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
            'login' => ['required', 'string', 'max:150'],
            'username' => ['sometimes', 'nullable', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $login = trim((string) ($this->input('login') ?: $this->input('username')));

        $this->merge([
            'login' => str_contains($login, '@') ? EmailNormalizer::normalize($login) : Str::lower($login),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'login.required' => 'Username, email, atau NISN wajib diisi',
            'login.max' => 'Username, email, atau NISN maksimal 150 karakter',
            'password.required' => 'Password wajib diisi',
        ];
    }
}
