<?php

namespace App\Rules;

use App\Exceptions\PhoneNumberValidationException;
use App\Models\Student;
use App\Services\PhoneNumberNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;

final class ValidStudentPhoneNumber implements ValidationRule
{
    public function __construct(
        private readonly PhoneNumberNormalizer $phoneNumberNormalizer,
        private readonly ?string $ignoreStudentId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        try {
            $normalizedPhone = $this->phoneNumberNormalizer->normalize((string) $value, 'ID');
        } catch (PhoneNumberValidationException) {
            $fail('Format nomor telepon tidak valid. Masukkan nomor telepon yang benar.');

            return;
        }

        $localPhone = '0' . substr($normalizedPhone, 3);
        $phoneVariants = array_unique([
            trim((string) $value),
            $normalizedPhone,
            substr($normalizedPhone, 1),
            $localPhone,
        ]);

        $hasDuplicate = Student::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->whereIn('phone', $phoneVariants)
            ->when($this->ignoreStudentId !== null, fn (Builder $query): Builder => $query->whereKeyNot($this->ignoreStudentId))
            ->exists();

        if ($hasDuplicate) {
            $fail('Nomor telepon sudah digunakan oleh siswa lain.');
        }
    }
}
