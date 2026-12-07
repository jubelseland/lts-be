<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\UserPushToken;
use App\Queries\PwaHomeQuery;
use App\Services\PushRegistrationService;
use App\Support\TenantLogoStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

trait SharedPwaEndpoints
{
    public function ssbProfile(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->tenant($user);
        $tenant = $user->tenant()->firstOrFail();

        return $this->success([
            'name' => $tenant->name,
            'image' => TenantLogoStorage::url($tenant->logo_path),
            'academy' => [
                'id' => $tenant->academy_code,
                'owner_name' => $tenant->owner_name,
                'founded_at' => $tenant->founded_at?->format('Y-m-d'),
                'short_name' => $tenant->short_name,
                'official_nickname' => $tenant->official_nickname,
                'description' => $tenant->description,
            ],
            'address' => [
                'full' => $tenant->main_address,
                'email' => $tenant->email,
                'province' => $tenant->main_province,
                'province_code' => $tenant->main_province_code,
                'city' => $tenant->main_city,
                'regency_code' => $tenant->main_regency_code,
                'district' => $tenant->main_district,
                'district_code' => $tenant->main_district_code,
                'village' => $tenant->main_village,
                'village_code' => $tenant->main_village_code,
                'postal_code' => $tenant->main_postal_code,
            ],
        ]);
    }

    public function adminContacts(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->tenant($user);
        $tenant = $user->tenant()->firstOrFail();
        $contacts = collect($tenant->admin_contacts ?? [])
            ->map(function (array $contact): ?array {
                $type = $contact['type'] ?? null;
                $name = $contact['name'] ?? $contact['label'] ?? null;
                $number = $contact['number'] ?? ($type === 'phone' ? ($contact['value'] ?? null) : null);

                if (! filled($number)) {
                    return null;
                }

                return [
                    'name' => filled($name) ? $name : 'Kontak Admin',
                    'number' => $number,
                ];
            })
            ->filter()
            ->values();

        if ($contacts->isEmpty() && filled($tenant->phone)) {
            $contacts->push([
                'name' => 'Kontak Utama',
                'number' => $tenant->phone,
            ]);
        } elseif (filled($tenant->phone) && ! $contacts->contains(fn (array $contact): bool => $contact['number'] === $tenant->phone)) {
            $contacts->push([
                'name' => 'Telepon Akademi',
                'number' => $tenant->phone,
            ]);
        }

        return $this->success($contacts->values()->all());
    }

    public function banners(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $this->tenant($user);

        return $this->success(app(PwaHomeQuery::class)->bannersFor($user));
    }

    public function banner(Request $request, string $banner): JsonResponse
    {
        $user = $this->user($request);
        $this->tenant($user);
        $data = app(PwaHomeQuery::class)->bannerFor($user, $banner);

        if ($data === null) {
            throw $this->notFound('Banner tidak ditemukan');
        }

        return $this->success($data, 'Detail banner berhasil diambil');
    }

    public function markPushToken(Request $request): JsonResponse
    {
        $user = $this->pwaUser($request);
        $data = $request->validate([
            'token' => ['nullable', 'string', 'max:500', 'required_without:fid', Rule::prohibitedIf($request->filled('fid'))],
            'fid' => ['nullable', 'string', 'max:500', 'required_without:token', Rule::prohibitedIf($request->filled('token'))],
            'platform' => ['required', 'string', Rule::in(['web', 'android', 'ios'])],
        ]);
        $registrations = app(PushRegistrationService::class);
        $registration = isset($data['fid'])
            ? $registrations->registerFirebaseInstallation($user, $data['fid'], $data['platform'], UserPushToken::CLIENT_PWA)
            : $registrations->register($user, $data['token'], $data['platform'], UserPushToken::CLIENT_PWA);

        return $this->success($registration->toArray());
    }

    public function removePushToken(Request $request, string $registration): JsonResponse
    {
        $user = $this->pwaUser($request);
        app(PushRegistrationService::class)->deactivateByIdentifier($user, $registration, UserPushToken::CLIENT_PWA);

        return $this->success(null, 'Push registration dinonaktifkan');
    }
}
