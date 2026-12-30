<?php

namespace App\Http\Requests\Api\V1;

use App\Models\StudentGuardian;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStudentGuardianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'relation' => ['required', 'string', Rule::in(StudentGuardian::RELATIONS)],
            'occupation' => ['sometimes', 'nullable', 'string', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'address' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama orang tua atau wali wajib diisi.',
            'relation.required' => 'Hubungan dengan siswa wajib dipilih.',
            'relation.in' => 'Hubungan yang dipilih tidak tersedia.',
        ];
    }
}
