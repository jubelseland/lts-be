<?php

namespace App\Filament\Lts\Resources\Competitions\Pages;

use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Competitions\CompetitionResource;
use App\Models\Competition;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionZoneScopeService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\EditRecord;

class EditCompetition extends EditRecord
{
    protected static string $resource = CompetitionResource::class;

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return app(CompetitionZoneScopeService::class)->syncRegionFromZone($data, $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('transition')
            ->label('Ubah status')
            ->schema([Select::make('status')->label('Status tujuan')->options(fn (Competition $record): array => collect(CompetitionStatus::cases())
                ->filter(fn (CompetitionStatus $status): bool => $record->status->canTransitionTo($status))
                ->mapWithKeys(fn (CompetitionStatus $status): array => [$status->value => $status->getLabel()])->all())->required()])
            ->visible(fn (Competition $record): bool => CompetitionResource::canEdit($record) && collect(CompetitionStatus::cases())
                ->contains(fn (CompetitionStatus $status): bool => $record->status->canTransitionTo($status)))
            ->action(fn (Competition $record, array $data, CompetitionLifecycleService $lifecycle): Competition => $lifecycle->transition($record, CompetitionStatus::from($data['status']))),
        ];
    }
}
