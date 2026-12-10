<?php

namespace App\Rules;

use App\Exceptions\PhoneNumberValidationException;
use App\Models\Employee;
use App\Models\IdentityPhone;
use App\Models\Student;
use App\Services\PhoneNumberNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class ValidEmployeePhoneNumber implements ValidationRule
{
    public function __construct(
        private readonly PhoneNumberNormalizer $phoneNumberNormalizer,
        private readonly ?string $ignoreEmployeeId = null,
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

        $identityId = $this->ignoreEmployeeId !== null
            ? Employee::query()->whereKey($this->ignoreEmployeeId)->value('canonical_identity_id')
            : null;

        $hasDuplicateEmployee = Employee::query()
            ->whereIn('phone', $phoneVariants)
            ->when($this->ignoreEmployeeId !== null, fn (Builder $query): Builder => $query->whereKeyNot($this->ignoreEmployeeId))
            ->when($identityId !== null, fn (Builder $query): Builder => $query->where(function (Builder $identityQuery) use ($identityId): void {
                $identityQuery->whereNull('canonical_identity_id')->orWhere('canonical_identity_id', '!=', $identityId);
            }))
            ->exists();

        $hasDuplicateStudent = Student::query()
            ->whereIn('phone', $phoneVariants)
            ->when($identityId !== null, fn (Builder $query): Builder => $query->where(function (Builder $identityQuery) use ($identityId): void {
                $identityQuery->whereNull('canonical_identity_id')->orWhere('canonical_identity_id', '!=', $identityId);
            }))
            ->exists();

        $hasDuplicateRegisteredPhone = Schema::hasTable('identity_phones')
            && IdentityPhone::query()
                ->where('phone_e164', $normalizedPhone)
                ->when($identityId !== null, fn (Builder $query): Builder => $query->where('canonical_identity_id', '!=', $identityId))
                ->exists();

        if ($hasDuplicateEmployee || $hasDuplicateStudent || $hasDuplicateRegisteredPhone) {
            $fail('Nomor telepon sudah digunakan siswa, Official, atau Pelatih lain.');
        }
    }
}
