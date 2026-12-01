<?php

namespace App\Rules;

use App\Services\AdministrativeAddressValidator;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidAdministrativeAddress implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = is_array($data['data'] ?? null) ? $data['data'] : $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (app(AdministrativeAddressValidator::class)->errors($this->data) as $messages) {
            foreach ($messages as $message) {
                $fail($message);
            }
        }
    }
}
