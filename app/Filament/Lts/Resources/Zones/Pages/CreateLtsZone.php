<?php

namespace App\Filament\Lts\Resources\Zones\Pages;

use App\Filament\Lts\Resources\Zones\LtsZoneResource;
use App\Models\LtsUser;
use App\Services\LtsZoneService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateLtsZone extends CreateRecord
{
    protected static string $resource = LtsZoneResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->hasPermission('regions.manage'), 403);

        return app(LtsZoneService::class)->create($data);
    }
}
