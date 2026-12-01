<?php

namespace App\Filament\App\Resources\TenantCmsProfiles\Pages;

use App\Filament\App\Resources\TenantCmsProfiles\TenantCmsProfileResource;
use App\Models\TenantCmsProfile;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateTenantCmsProfile extends CreateRecord
{
    protected static string $resource = TenantCmsProfileResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();

        if (! $user instanceof User || blank($user->tenant_id) || TenantCmsProfile::query()->where('tenant_id', $user->tenant_id)->exists()) {
            throw ValidationException::withMessages(['tenant_id' => 'Profil CMS SSB untuk tenant ini sudah tersedia.']);
        }

        $data['tenant_id'] = $user->tenant_id;
        $data['status'] = 'draft';
        $data['published_at'] = null;

        return $data;
    }
}
