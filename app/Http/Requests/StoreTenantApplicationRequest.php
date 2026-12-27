<?php

namespace App\Http\Requests;

use App\Models\TenantApplication;
use App\Rules\ValidTenantApplicationPhoneNumber;
use App\Services\PhoneNumberNormalizer;
use App\Services\SubscriptionService;
use App\Services\TenantApplicationEmailVerification;
use App\Services\TenantSlugRegistry;
use App\Support\EmailNormalizer;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTenantApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'academy_name' => ['required', 'string', 'max:150'],
            'slug' => [
                'required',
                'string',
                'max:63',
                'regex:/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! app(TenantSlugRegistry::class)->isAvailable((string) $value)) {
                        $fail('Alamat halaman tidak tersedia. Silakan pilih nama lain.');
                    }
                },
            ],
            'contact_name' => ['required', 'string', 'max:150'],
            'email' => self::emailRules(),
            'email_verification_token' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! app(TenantApplicationEmailVerification::class)->isVerified((string) $value, $this->input('email'))) {
                        $fail('Verifikasi email narahubung dengan kode yang kami kirim sebelum mengirim pengajuan.');
                    }
                },
            ],
            'phone' => [
                'required',
                'string',
                'max:20',
                new ValidTenantApplicationPhoneNumber(app(PhoneNumberNormalizer::class)),
            ],
            'province_code' => ['required', 'string', 'size:2'],
            'regency_code' => ['required', 'string', 'size:5'],
            'district_code' => ['nullable', 'string', 'size:8'],
            'village_code' => ['nullable', 'string', 'max:13'],
            'address' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'message' => ['nullable', 'string', 'max:3000'],
            'privacy_consent' => ['accepted'],
            ...$this->subscriptionRules(),
        ];
    }

    /**
     * Shared with the email code request, so an address that cannot apply is refused before a code is sent.
     *
     * @return list<mixed>
     */
    public static function emailRules(): array
    {
        return [
            'required',
            config('app.validate_email_dns') ? 'email:rfc,dns' : 'email:rfc',
            'max:150',
            Rule::unique('tenant_applications', 'email')
                ->where(fn (Builder $query): Builder => $query->whereIn('status', [
                    TenantApplication::STATUS_PENDING,
                    TenantApplication::STATUS_APPROVED,
                ])),
        ];
    }

    /** @return array<string, string> */
    public static function emailMessages(): array
    {
        return [
            'email.email' => 'Email tidak valid atau domainnya tidak dapat menerima email. Periksa penulisannya (contoh: nama@gmail.com).',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => EmailNormalizer::normalize($this->input('email')),
            'phone' => trim((string) $this->input('phone', '')),
            'slug' => app(TenantSlugRegistry::class)->normalize((string) $this->input('slug', '')),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...self::emailMessages(),
            'email_verification_token.required' => 'Verifikasi email narahubung dengan kode yang kami kirim sebelum mengirim pengajuan.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'phone.max' => 'Nomor WhatsApp maksimal 20 karakter.',
            'subscription_plan_id.required' => 'Pilih paket langganan.',
            'subscription_plan_id.in' => 'Paket yang dipilih tidak tersedia.',
            'month_count.required' => 'Pilih siklus pembayaran.',
            'month_count.integer' => 'Siklus yang dipilih tidak tersedia.',
            'month_count.in' => 'Siklus yang dipilih tidak tersedia.',
        ];
    }

    /** @return array<string, list<mixed>> */
    private function subscriptionRules(): array
    {
        $plans = app(SubscriptionService::class)->signupPlans();

        if ($plans->isEmpty()) {
            return [
                'subscription_plan_id' => ['exclude'],
                'month_count' => ['exclude'],
            ];
        }

        $cycles = $plans->firstWhere('id', $this->input('subscription_plan_id'))?->cycleMonths() ?? [];

        return [
            'subscription_plan_id' => ['required', 'string', Rule::in($plans->modelKeys())],
            'month_count' => ['required', 'integer', Rule::in($cycles)],
        ];
    }
}
