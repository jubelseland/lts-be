<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSquadMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'uuid', Rule::exists('students', 'id')->where('tenant_id', $this->user()?->tenant_id)],
            'squad_id' => ['required', 'uuid', Rule::exists('squads', 'id')->where('tenant_id', $this->user()?->tenant_id)],
            'starts_at' => ['sometimes', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'student_id.required' => 'Siswa wajib dipilih.',
            'student_id.exists' => 'Siswa tidak ditemukan pada SSB ini.',
            'squad_id.required' => 'Squad wajib dipilih.',
            'squad_id.exists' => 'Squad tidak ditemukan pada SSB ini.',
        ];
    }
}
