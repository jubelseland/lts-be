<?php

namespace App\Filament\App\Resources\TrainingPeriods\Pages;

use App\Actions\Training\SaveTrainingPeriod;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\TrainingPeriods\TrainingPeriodResource;
use App\Models\TrainingPeriod;
use App\Models\User;
use Filament\Actions\Action;

class ManageTrainingPeriods extends ManageTenantRecords
{
    protected static string $resource = TrainingPeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createPeriod')
                ->label('Tambah Periode Akademik')
                ->schema(TrainingPeriodResource::periodFormComponents())
                ->visible(fn (): bool => TrainingPeriodResource::canCreate())
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);

                    TrainingPeriodResource::runPeriodAction(
                        fn (): TrainingPeriod => app(SaveTrainingPeriod::class)($user, $data),
                        'Periode akademik dibuat',
                    );
                }),
        ];
    }
}
