<?php

namespace App\Http\Requests\Api\V1;

use App\Support\StudentValueLabel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCoachProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('gender')) {
            $this->merge(['gender' => StudentValueLabel::normalizeGender($this->input('gender'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'full_name' => ['sometimes', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address' => ['sometimes', 'nullable', 'string'],
            'birth_place' => ['sometimes', 'nullable', 'string', 'max:150'],
            'birth_date' => ['sometimes', 'nullable', 'date'],
            'join_date' => ['sometimes', 'nullable', 'date'],
            'gender' => ['sometimes', 'nullable', Rule::in(array_keys(StudentValueLabel::genderOptions()))],
            'religion' => ['sometimes', 'nullable', Rule::in(['islam', 'kristen', 'katolik', 'hindu', 'buddha', 'konghucu', 'lainnya'])],
            'license_number' => ['sometimes', 'nullable', 'string', 'max:100', Rule::unique('coach_profiles', 'license_number')->where('tenant_id', $this->user()?->tenant_id)->ignore($this->route('coachProfile'))],
        ];
    }
}
