<?php

namespace App\Filament\Lts\Resources\Roles\Pages;

use App\Filament\Lts\Resources\Roles\LtsRoleResource;
use App\Models\LtsRole;
use App\Models\LtsUser;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLtsRole extends EditRecord
{
    protected static string $resource = LtsRoleResource::class;

    public static bool $formActionsAreSticky = true;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        abort_unless($record instanceof LtsRole, 404);

        return [...$data, 'permission_groups' => LtsRoleResource::groupedPermissionIds($record)];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->hasPermission('lts-roles.manage'), 403);
        abort_unless($record instanceof LtsRole && ! $record->is_system, 403);

        $permissionIds = LtsRoleResource::permissionIdsFromFormData($data);
        unset($data['permission_groups'], $data['is_system']);

        $record->update($data);
        $record->permissions()->sync($permissionIds);

        return $record;
    }
}
