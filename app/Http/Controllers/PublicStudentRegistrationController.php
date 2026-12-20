<?php

namespace App\Http\Controllers;

use App\Enums\CmsPublicationStatus;
use App\Http\Requests\StorePublicStudentRegistrationRequest;
use App\Models\Tenant;
use App\Services\PublicStudentRegistrationQuota;
use App\Services\PublicStudentRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicStudentRegistrationController extends Controller
{
    public function create(string $slug): View
    {
        $tenant = $this->openTenant($slug);

        return view('student-registration', compact('tenant'));
    }

    public function store(StorePublicStudentRegistrationRequest $request, string $slug, PublicStudentRegistrationService $registrationService): RedirectResponse
    {
        $tenant = $this->openTenant($slug);
        $data = $request->validated();

        $student = $registrationService->register($tenant, $data);

        return redirect()
            ->route('ssb.registration.success', ['slug' => $tenant->slug])
            ->with('student_registration_confirmation', [
                'reference' => $student->student_code,
                'email' => $data['email'] ?? null,
                'phone' => $data['guardian_phone'],
                'tenant_name' => $tenant->name,
            ]);
    }

    public function success(string $slug, Request $request): View | RedirectResponse
    {
        $tenant = $this->publishedTenant($slug);
        $confirmation = $request->session()->get('student_registration_confirmation');

        if (! is_array($confirmation)) {
            return redirect()->route('ssb.registration.create', ['slug' => $tenant->slug]);
        }

        return view('student-registration-success', compact('tenant', 'confirmation'));
    }

    private function openTenant(string $slug): Tenant
    {
        $tenant = $this->publishedTenant($slug);
        $profile = $tenant->cmsProfile;

        abort_unless(
            $profile->isRegistrationWindowOpen($tenant) && app(PublicStudentRegistrationQuota::class)->hasAvailableSlots($tenant, $profile),
            404,
        );

        return $tenant;
    }

    private function publishedTenant(string $slug): Tenant
    {
        $tenant = Tenant::query()
            ->where('status', 'active')
            ->where('slug', strtolower(trim($slug)))
            ->with('cmsProfile')
            ->firstOrFail();
        $profile = $tenant->cmsProfile;

        abort_unless($profile !== null && $profile->status === CmsPublicationStatus::Published, 404);

        return $tenant;
    }
}
