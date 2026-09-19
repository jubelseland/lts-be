<?php

namespace App\Http\Requests\Api\V1;

use App\Models\CoachSquadAssignment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCoachSquadAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'squad_id' => ['required', 'uuid', Rule::exists('squads', 'id')->where('tenant_id', $this->user()?->tenant_id)],
            'coach_profile_id' => ['required', 'uuid', Rule::exists('coach_profiles', 'id')->where('tenant_id', $this->user()?->tenant_id)],
            'assignment_type' => ['required', 'string', Rule::in([CoachSquadAssignment::TYPE_HEAD])],
            'starts_at' => ['sometimes', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'squad_id.exists' => 'Squad tidak ditemukan pada SSB ini.',
            'coach_profile_id.exists' => 'Profil pelatih tidak ditemukan pada SSB ini.',
            'assignment_type.in' => 'Setiap tim hanya dapat memiliki satu pelatih utama.',
            'ends_at.after_or_equal' => 'Tanggal selesai tidak boleh mendahului tanggal mulai.',
        ];
    }
}
