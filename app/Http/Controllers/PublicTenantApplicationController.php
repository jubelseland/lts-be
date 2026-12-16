<?php

namespace App\Http\Controllers;

use App\Contracts\AdministrativeRegionProvider;
use App\Http\Requests\StoreTenantApplicationRequest;
use App\Models\TenantApplication;
use App\Services\AdministrativeAddressValidator;
use App\Services\LtsWorkflowNotificationService;
use App\Services\PhoneNumberNormalizer;
use App\Services\PlatformWorkflowNotificationService;
use App\Services\SubscriptionService;
use App\Services\TenantSubdomainRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicTenantApplicationController extends Controller
{
    /** While plans are on offer one is chosen first; the form follows on the same address. */
    public function create(Request $request, AdministrativeRegionProvider $regions, SubscriptionService $subscriptions): View
    {
        $plans = $subscriptions->signupPlans();
        $selectedPlan = $plans->firstWhere('id', $request->old('subscription_plan_id', $request->query('paket')));
        $requested = $request->old('month_count', $request->query('siklus'));
        $offered = $selectedPlan?->cycleMonths() ?? $plans->flatMap->cycleMonths()->unique()->sort()->values()->all();

        return view('tenant-application', [
            'provinces' => $regions->provinces(),
            'plans' => $plans,
            'selectedPlan' => $selectedPlan,
            'selectedMonths' => is_numeric($requested) && in_array((int) $requested, $offered, true) ? (int) $requested : ($offered[0] ?? 1),
        ]);
    }

    public function regions(string $level, Request $request, AdministrativeRegionProvider $regions): JsonResponse
    {
        $options = match ($level) {
            'regencies' => $regions->findProvince((string) $request->query('province_code'))
                ? $regions->regencies((string) $request->query('province_code'))
                : abort(404),
            'districts' => $regions->findRegency((string) $request->query('regency_code'))
                ? $regions->districts((string) $request->query('regency_code'))
                : abort(404),
            'villages' => $regions->findDistrict((string) $request->query('district_code'))
                ? $regions->villages((string) $request->query('district_code'))
                : abort(404),
            default => abort(404),
        };

        return response()->json($options)
            ->header('Cache-Control', 'private, max-age=3600');
    }

    public function checkSubdomainAvailability(Request $request, TenantSubdomainRegistry $subdomains): JsonResponse
    {
        $validated = $request->validate([
            'subdomain' => ['required', 'string', 'max:63'],
        ]);
        $subdomain = $subdomains->normalize($validated['subdomain']);
        $valid = $subdomains->isValid($subdomain);
        $available = $valid && $subdomains->isAvailable($subdomain);

        return response()->json([
            'available' => $available,
            'message' => $available
                ? 'Subdomain tersedia.'
                : ($valid ? 'Subdomain sudah digunakan atau tidak dapat dipakai.' : 'Gunakan 1–63 huruf kecil, angka, atau tanda hubung; tanpa tanda hubung di awal atau akhir.'),
            'portal' => $valid ? $subdomain . '.' . config('tenancy.base_domain') : null,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(
        StoreTenantApplicationRequest $request,
        AdministrativeRegionProvider $regions,
        AdministrativeAddressValidator $addressValidator,
        PhoneNumberNormalizer $phoneNormalizer,
    ): RedirectResponse {
        $validated = $request->validated();
        $addressValidator->validate([
            'province_code' => $validated['province_code'],
            'regency_code' => $validated['regency_code'],
            'district_code' => $validated['district_code'] ?? null,
            'village_code' => $validated['village_code'] ?? null,
        ]);

        $province = $regions->findProvince($validated['province_code']);
        $regency = $regions->findRegency($validated['regency_code']);
        $district = filled($validated['district_code'] ?? null)
            ? $regions->findDistrict($validated['district_code'])
            : null;
        $village = filled($validated['village_code'] ?? null)
            ? $regions->findVillage($validated['village_code'])
            : null;

        $application = TenantApplication::query()->create([
            'academy_name' => trim($validated['academy_name']),
            'subdomain' => $validated['subdomain'],
            'contact_name' => trim($validated['contact_name']),
            'email' => $validated['email'],
            'phone' => $phoneNormalizer->normalize($validated['phone'], 'ID'),
            'province' => $province['name'],
            'province_code' => $province['code'],
            'city' => $regency['name'],
            'regency_code' => $regency['code'],
            'district_code' => $district['code'] ?? null,
            'district' => $district['name'] ?? null,
            'village_code' => $village['code'] ?? null,
            'village' => $village['name'] ?? null,
            'postal_code' => $village['postal_code'] ?? null,
            'address' => filled($validated['address'] ?? null) ? trim($validated['address']) : null,
            'website' => filled($validated['website'] ?? null) ? trim($validated['website']) : null,
            'message' => filled($validated['message'] ?? null) ? trim($validated['message']) : null,
            'privacy_consent_at' => now(),
            'status' => TenantApplication::STATUS_PENDING,
            'subscription_plan_id' => $validated['subscription_plan_id'] ?? null,
            'month_count' => $validated['month_count'] ?? null,
        ]);

        app(LtsWorkflowNotificationService::class)->tenantApplicationSubmitted((string) $application->getKey());
        app(PlatformWorkflowNotificationService::class)->tenantApplicationSubmitted((string) $application->getKey());

        return to_route('tenant-applications.submitted')->with('submitted_email', $validated['email']);
    }

    public function submitted(): View
    {
        return view('tenant-application-submitted');
    }
}
