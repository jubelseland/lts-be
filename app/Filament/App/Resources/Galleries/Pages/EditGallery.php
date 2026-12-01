<?php

namespace App\Filament\App\Resources\Galleries\Pages;

use App\Filament\App\Resources\Galleries\GalleryResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditGallery extends EditRecord
{
    protected static string $resource = GalleryResource::class;

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $user = auth()->user();

        abort_unless($user instanceof User && filled($user->tenant_id), 403);

        return [...$data, 'tenant_id' => $user->tenant_id];
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('Hapus')
                ->visible(fn (): bool => GalleryResource::canDelete($this->record))
                ->modalDescription(fn (): string => GalleryResource::deleteConfirmationDescription($this->record)),
        ];
    }
}
