<?php

namespace App\Filament\App\Resources\Galleries\Pages;

use App\Filament\App\Resources\Galleries\GalleryResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateGallery extends CreateRecord
{
    protected static string $resource = GalleryResource::class;

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();

        abort_unless($user instanceof User && filled($user->tenant_id), 403);

        return [...$data, 'tenant_id' => $user->tenant_id];
    }
}
