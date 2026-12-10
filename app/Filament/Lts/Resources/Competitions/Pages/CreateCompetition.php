<?php

namespace App\Filament\Lts\Resources\Competitions\Pages;

use App\Filament\Lts\Resources\Competitions\CompetitionResource;
use App\Services\CompetitionZoneScopeService;
use Filament\Resources\Pages\CreateRecord;

class CreateCompetition extends CreateRecord
{
    protected static string $resource = CompetitionResource::class;

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return app(CompetitionZoneScopeService::class)->syncRegionFromZone($data);
    }
}
