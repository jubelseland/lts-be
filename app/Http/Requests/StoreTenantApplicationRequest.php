<?php

namespace App\Http\Requests;

use App\Enums\BillingCycle;
use App\Models\TenantApplication;
use App\Rules\ValidTenantApplicationPhoneNumber;
use App\Services\PhoneNumberNormalizer;
use App\Services\SubscriptionService;
use App\Services\TenantSubdomainRegistry;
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
            'subdomain' => [
                'required',
                'string',
                'max:63',
                'regex:/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! app(TenantSubdomainRegistry::class)->isAvailable((string) $value)) {
                        $fail('Subdomain tidak tersedia. Silakan pilih nama lain.');
                    }
                },
            ],
            'contact_name' => ['required', 'string', 'max:150'],
            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('tenant_applications', 'email')
                    ->where(fn (Builder $query): Builder => $query->whereIn('status', [
                        TenantApplication::STATUS_PENDING,
                        TenantApplication::STATUS_APPROVED,
                    ])),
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

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => EmailNormalizer::normalize($this->input('email')),
            'phone' => trim((string) $this->input('phone', '')),
            'subdomain' => app(TenantSubdomainRegistry::class)->normalize((string) $this->input('subdomain', '')),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'phone.max' => 'Nomor WhatsApp maksimal 20 karakter.',
            'subscription_plan_id.required' => 'Pilih paket langganan.',
            'subscription_plan_id.in' => 'Paket yang dipilih tidak tersedia.',
            'billing_cycle.required' => 'Pilih siklus pembayaran.',
            'month_count.required' => 'Isi jumlah bulan.',
            'month_count.between' => 'Jumlah bulan harus antara 1 dan ' . BillingCycle::MAX_MONTH_COUNT . '.',
        ];
    }

    /** @return array<string, list<mixed>> */
    private function subscriptionRules(): array
    {
        $plans = app(SubscriptionService::class)->signupPlans();

        if ($plans->isEmpty()) {
            return [
                'subscription_plan_id' => ['exclude'],
                'billing_cycle' => ['exclude'],
                'month_count' => ['exclude'],
            ];
        }

        return [
            'subscription_plan_id' => ['required', 'string', Rule::in($plans->modelKeys())],
            'billing_cycle' => ['required', Rule::enum(BillingCycle::class)],
            'month_count' => ['exclude_unless:billing_cycle,monthly', 'required', 'integer', 'between:1,' . BillingCycle::MAX_MONTH_COUNT],
        ];
    }
}
