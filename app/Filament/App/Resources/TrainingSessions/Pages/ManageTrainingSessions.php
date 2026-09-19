<?php

namespace App\Filament\App\Resources\TrainingSessions\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\TrainingSessions\TrainingSessionResource;
use App\Filament\App\Resources\TrainingSessions\Widgets\TrainingSessionCalendarWidget;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class ManageTrainingSessions extends ManageTenantRecords
{
    protected static string $resource = TrainingSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Periode akademik aktif: ' . TrainingSessionResource::activePeriodLabel();
    }

    /**
     * @return array<class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [TrainingSessionCalendarWidget::class];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([]);
    }
}
