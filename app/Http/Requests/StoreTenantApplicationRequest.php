<?php

namespace App\Http\Requests;

use App\Models\TenantApplication;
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
            'phone' => ['required', 'string', 'max:30'],
            'province_code' => ['required', 'string', 'size:2'],
            'regency_code' => ['required', 'string', 'size:5'],
            'district_code' => ['nullable', 'string', 'size:8'],
            'village_code' => ['nullable', 'string', 'max:13'],
            'address' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'message' => ['nullable', 'string', 'max:3000'],
            'privacy_consent' => ['accepted'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => EmailNormalizer::normalize($this->input('email')),
            'subdomain' => app(TenantSubdomainRegistry::class)->normalize((string) $this->input('subdomain', '')),
        ]);
    }
}
