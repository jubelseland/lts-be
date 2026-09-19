<?php

namespace App\Http\Requests\Api\V1;

use App\Models\StudentSquadMembership;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SquadMembershipIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort' => ['sometimes', 'string', Rule::in(['starts_at', '-starts_at', 'ends_at', '-ends_at', 'created_at', '-created_at'])],
            'squad_id' => ['sometimes', 'uuid'],
            'student_id' => ['sometimes', 'uuid'],
            'status' => ['sometimes', 'string', Rule::in([
                StudentSquadMembership::STATUS_ACTIVE,
                StudentSquadMembership::STATUS_ENDED,
            ])],
        ];
    }
}
