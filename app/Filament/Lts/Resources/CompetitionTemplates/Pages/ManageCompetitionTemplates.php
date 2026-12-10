<?php

namespace App\Filament\Lts\Resources\CompetitionTemplates\Pages;

use App\Filament\Lts\Resources\CompetitionTemplates\CompetitionTemplateResource;
use Filament\Resources\Pages\ManageRecords;

class ManageCompetitionTemplates extends ManageRecords
{
    protected static string $resource = CompetitionTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
