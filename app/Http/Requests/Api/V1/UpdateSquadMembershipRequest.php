<?php

namespace App\Http\Requests\Api\V1;

use App\Models\StudentSquadMembership;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSquadMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'ends_at' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'string', Rule::in([
                StudentSquadMembership::STATUS_ACTIVE,
                StudentSquadMembership::STATUS_ENDED,
            ])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ends_at.date' => 'Tanggal selesai harus berupa tanggal yang valid.',
            'status.in' => 'Status membership tidak dikenal.',
        ];
    }
}
