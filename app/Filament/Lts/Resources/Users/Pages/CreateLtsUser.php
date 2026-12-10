<?php

namespace App\Filament\Lts\Resources\Users\Pages;

use App\Filament\Lts\Resources\Users\LtsUserResource;
use App\Models\LtsUser;
use App\Services\LtsUserManagementService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateLtsUser extends CreateRecord
{
    protected static string $resource = LtsUserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->hasPermission('lts-users.manage'), 403);

        return app(LtsUserManagementService::class)->create($data, $actor);
    }
}
