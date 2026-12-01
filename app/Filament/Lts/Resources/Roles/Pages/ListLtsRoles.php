<?php

namespace App\Filament\Lts\Resources\Roles\Pages;

use App\Filament\Lts\Resources\Roles\LtsRoleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLtsRoles extends ListRecords
{
    protected static string $resource = LtsRoleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->visible(fn (): bool => LtsRoleResource::canCreate())];
    }
}
