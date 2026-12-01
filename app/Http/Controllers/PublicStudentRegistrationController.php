<?php

namespace App\Http\Controllers;

use App\Enums\CmsPublicationStatus;
use App\Models\Tenant;
use App\Services\PublicStudentRegistrationQuota;
use App\Services\PublicStudentRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicStudentRegistrationController extends Controller
{
    public function create(string $tenantIdentifier): View | RedirectResponse
    {
        $tenant = $this->openTenant($tenantIdentifier);

        if (! request()->routeIs('tenant-portal.*')) {
            return redirect()->route('tenant-portal.registration.create', ['subdomain' => $tenant->subdomain], 301);
        }

        return view('student-registration', compact('tenant'));
    }

    public function store(Request $request, string $tenantIdentifier, PublicStudentRegistrationService $registrationService): RedirectResponse
    {
        $tenant = $this->openTenant($tenantIdentifier);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'birth_date' => ['required', 'date', 'before:today'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'address' => ['nullable', 'string', 'max:2000'],
            'guardian_name' => ['required', 'string', 'max:150'],
            'guardian_relation' => ['required', Rule::in(['father', 'mother', 'guardian', 'other'])],
            'guardian_phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'consent' => ['accepted'],
        ], [
            'consent.accepted' => 'Persetujuan orang tua atau wali wajib diberikan untuk melanjutkan.',
        ]);

        $student = $registrationService->register($tenant, $data);

        return redirect()
            ->route('tenant-portal.registration.success', ['subdomain' => $tenant->subdomain])
            ->with('student_registration_confirmation', [
                'reference' => $student->student_code,
                'email' => $data['email'] ?? null,
                'tenant_name' => $tenant->name,
            ]);
    }

    public function success(string $tenantIdentifier, Request $request): View | RedirectResponse
    {
        $tenant = $this->publishedTenant($tenantIdentifier);
        $confirmation = $request->session()->get('student_registration_confirmation');

        if (! is_array($confirmation)) {
            return redirect()->route('tenant-portal.registration.create', ['subdomain' => $tenant->subdomain]);
        }

        return view('student-registration-success', compact('tenant', 'confirmation'));
    }

    private function openTenant(string $tenantIdentifier): Tenant
    {
        $tenant = $this->publishedTenant($tenantIdentifier);
        $profile = $tenant->cmsProfile;

        $registrationIsOpen =
            $profile->registration_open
            && ($profile->registration_deadline === null || $profile->registration_deadline->isToday() || $profile->registration_deadline->isFuture());

        abort_unless(
            $registrationIsOpen && app(PublicStudentRegistrationQuota::class)->hasAvailableSlots($tenant, $profile),
            404,
        );

        return $tenant;
    }

    private function publishedTenant(string $tenantIdentifier): Tenant
    {
        $tenantQuery = Tenant::query()->where('status', 'active');
        if (request()->routeIs('tenant-portal.*')) {
            $tenantQuery->where('subdomain', strtolower(trim($tenantIdentifier)));
        } else {
            $tenantQuery->where('slug', strtolower(trim($tenantIdentifier)));
        }

        $tenant = $tenantQuery
            ->with('cmsProfile')
            ->firstOrFail();
        $profile = $tenant->cmsProfile;

        abort_unless($profile !== null && $profile->status === CmsPublicationStatus::Published, 404);

        return $tenant;
    }
}
