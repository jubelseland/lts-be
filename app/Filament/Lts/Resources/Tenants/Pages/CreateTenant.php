<?php

namespace App\Filament\Lts\Resources\Tenants\Pages;

use App\Filament\Lts\Resources\Tenants\TenantResource;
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
        $actor = static::getResource()::operator();
        abort_unless($actor !== null, 403);

        return app(LtsTenantService::class)->create($data, $actor);
    }
}
