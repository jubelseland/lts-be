<?php

namespace App\Filament\App\Resources\Pages;

use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Contracts\Support\Htmlable;

abstract class ManageTenantRecords extends ManageRecords
{
    public function hasResourceBreadcrumbs(): bool
    {
        return true;
    }

    public function getBreadcrumb(): ?string
    {
        return 'Daftar';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Daftar ' . static::getResource()::getTitleCasePluralModelLabel();
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::getResource()::canViewAny(), 403);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat ' . static::getResource()::getModelLabel())
                ->mutateDataUsing(function (array $data): array {
                    $user = auth()->user();

                    return $user instanceof User
                        ? [...$data, 'tenant_id' => $user->tenant_id]
                        : $data;
                })
                ->visible(fn (): bool => static::getResource()::canCreate()),
        ];
    }
}
