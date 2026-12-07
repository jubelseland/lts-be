<?php

namespace App\Rules;

use App\Exceptions\PhoneNumberValidationException;
use App\Models\Employee;
use App\Models\IdentityPhone;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantAdminContactPhone;
use App\Models\TenantApplication;
use App\Services\PhoneNumberNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

final class ValidTenantApplicationPhoneNumber implements ValidationRule
{
    private const NORMALIZED_PHONE_EXPRESSION = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), '-', ''), ' ', ''), '.', ''), '(', ''), ')', '')";

    public function __construct(private readonly PhoneNumberNormalizer $phoneNumberNormalizer) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $input = trim((string) $value);

        if (preg_match('/\A\+?[0-9]+\z/', $input) !== 1) {
            $fail('Nomor WhatsApp hanya boleh berisi angka (contoh: 081234567890 atau +6281234567890) dan tidak menerima teks.');

            return;
        }

        try {
            $normalizedPhone = $this->phoneNumberNormalizer->normalize($input, 'ID');
        } catch (PhoneNumberValidationException) {
            $fail('Format nomor WhatsApp tidak valid. Masukkan nomor aktif yang benar (contoh: 081234567890 atau +6281234567890).');

            return;
        }

        if ($this->isRegisteredInDatabase($input, $normalizedPhone)) {
            $fail('Nomor WhatsApp sudah terdaftar di sistem. Gunakan nomor WhatsApp lain yang belum digunakan.');
        }
    }

    private function isRegisteredInDatabase(string $rawInput, string $normalizedPhone): bool
    {
        $variants = [$rawInput, $normalizedPhone, substr($normalizedPhone, 1)];

        if (str_starts_with($normalizedPhone, '+62')) {
            $variants[] = '0' . substr($normalizedPhone, 3);
        }

        $variants = array_values(array_unique(array_filter($variants)));

        if ($this->matchesNormalizedPhone(
            TenantApplication::query()->whereIn('status', [TenantApplication::STATUS_PENDING, TenantApplication::STATUS_APPROVED]),
            $variants,
        )) {
            return true;
        }

        if ($this->matchesNormalizedPhone(Tenant::query(), $variants)) {
            return true;
        }

        if (Schema::hasTable('tenant_admin_contact_phones')
            && TenantAdminContactPhone::query()
                ->whereNull('removed_at')
                ->where('phone_e164', $normalizedPhone)
                ->exists()) {
            return true;
        }

        if (Schema::hasTable('identity_phones')
            && IdentityPhone::query()
                ->where('phone_e164', $normalizedPhone)
                ->exists()) {
            return true;
        }

        if ($this->matchesNormalizedPhone(Employee::query()->whereNotNull('phone'), $variants)) {
            return true;
        }

        return $this->matchesNormalizedPhone(Student::query()->whereNotNull('phone'), $variants);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $variants
     */
    private function matchesNormalizedPhone(Builder $query, array $variants): bool
    {
        $placeholders = implode(', ', array_fill(0, count($variants), '?'));

        return $query
            ->whereRaw(self::NORMALIZED_PHONE_EXPRESSION . " IN ({$placeholders})", $variants)
            ->exists();
    }
}
