<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Student;
use App\Support\EmailNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStudentProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => EmailNormalizer::normalize($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:150'],
            'nationality' => ['sometimes', 'string', Rule::in(array_keys(Student::nationalityOptions()))],
            'email' => ['sometimes', 'nullable', 'email', 'max:150', Rule::unique('users', 'email')->where('tenant_id', $this->user()?->tenant_id)->ignore($this->user()?->getKey())],
            'address' => ['sometimes', 'nullable', 'string'],
            'birth_date' => ['sometimes', 'date', 'before_or_equal:today'],
            'birth_place' => ['sometimes', 'nullable', 'string', 'max:150'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:50'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ];
    }
}
