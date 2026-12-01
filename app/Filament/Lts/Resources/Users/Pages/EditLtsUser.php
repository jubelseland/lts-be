<?php

namespace App\Filament\Lts\Resources\Users\Pages;

use App\Filament\Lts\Resources\Users\LtsUserResource;
use App\Models\LtsUser;
use App\Services\LtsUserManagementService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLtsUser extends EditRecord
{
    protected static string $resource = LtsUserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        abort_unless($record instanceof LtsUser, 404);

        return [...$data, 'role_ids' => $record->roles()->pluck('lts_roles.id')->all()];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->hasPermission('lts-users.manage'), 403);
        abort_unless($record instanceof LtsUser, 404);

        return app(LtsUserManagementService::class)->update($record, $data, $actor);
    }
}
