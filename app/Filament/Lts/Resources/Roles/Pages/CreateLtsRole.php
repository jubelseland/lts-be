<?php

namespace App\Filament\Lts\Resources\Roles\Pages;

use App\Filament\Lts\Resources\Roles\LtsRoleResource;
use App\Models\LtsRole;
use App\Models\LtsUser;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateLtsRole extends CreateRecord
{
    protected static string $resource = LtsRoleResource::class;

    public static bool $formActionsAreSticky = true;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->hasPermission('lts-roles.manage'), 403);

        $permissionIds = LtsRoleResource::permissionIdsFromFormData($data);
        unset($data['permission_groups']);
        $data['is_system'] = false;

        $role = LtsRole::query()->create($data);
        $role->permissions()->sync($permissionIds);

        return $role;
    }
}
