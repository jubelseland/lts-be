<?php

namespace App\Filament\App\Resources\TenantCmsProfiles\Pages;

use App\Filament\App\Resources\TenantCmsProfiles\TenantCmsProfileResource;
use App\Models\TenantCmsProfile;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateTenantCmsProfile extends CreateRecord
{
    protected static string $resource = TenantCmsProfileResource::class;

    protected static bool $canCreateAnother = false;

    public function getSubheading(): ?string
    {
        return 'Cukup isi yang sudah siap, sisanya bisa menyusul. Profil disimpan sebagai draf dan baru tampil setelah diterbitkan.';
    }

    /**
     * Upload fields reload their files between the save and the redirect. An SSB may only have one profile,
     * so those requests would be refused as a second create and shown to the admin as an error.
     */
    protected function authorizeAccess(): void
    {
        if ($this->record instanceof TenantCmsProfile && TenantCmsProfileResource::canEdit($this->record)) {
            return;
        }

        parent::authorizeAccess();
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Simpan sebagai draf');
    }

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
