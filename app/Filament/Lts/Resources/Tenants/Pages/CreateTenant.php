<?php

namespace App\Filament\Lts\Resources\Tenants\Pages;

use App\Filament\Lts\Resources\Tenants\TenantResource;
use App\Models\LtsUser;
use App\Services\LtsTenantService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateTenant extends CreateRecord
{
    protected static string $resource = TenantResource::class;

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'SSB baru berhasil ditambahkan';
    }

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser, 403);

        return app(LtsTenantService::class)->create($data, $actor);
    }
}
