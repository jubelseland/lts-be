<?php

namespace App\Filament\App\Resources\Roles\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Roles\RoleResource;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\CreateAction;

class ManageRoles extends ManageTenantRecords
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Role')
                ->modalHeading('Tambah Role Baru')
                ->modalSubmitActionLabel('Simpan Role')
                ->mutateDataUsing(function (array $data): array {
                    $user = auth()->user();

                    return $user instanceof User
                        ? [
                            ...$data,
                            'tenant_id' => $user->tenant_id,
                            'code' => RoleResource::codeFromName($data['name'] ?? null),
                        ]
                        : $data;
                })
                ->after(function (Role $record): void {
                    $record->permissions()->sync(RoleResource::defaultPermissionIds());
                })
                ->visible(fn (): bool => RoleResource::canCreate()),
        ];
    }
}
