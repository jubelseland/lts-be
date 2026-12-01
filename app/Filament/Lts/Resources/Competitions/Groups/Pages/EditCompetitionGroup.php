<?php

namespace App\Filament\Lts\Resources\Competitions\Groups\Pages;

use App\Filament\Lts\Resources\Competitions\Groups\CompetitionGroupResource;
use App\Models\CompetitionGroup;
use App\Models\LtsUser;
use App\Services\CompetitionGroupService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCompetitionGroup extends EditRecord
{
    protected static string $resource = CompetitionGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            Action::make('delete')
                ->label('Hapus grup')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (CompetitionGroup $record): bool => CompetitionGroupResource::canDelete($record))
                ->action(function (CompetitionGroup $record): void {
                    $actor = auth('lts')->user();

                    if (! $actor instanceof LtsUser) {
                        throw ValidationException::withMessages(['actor' => 'Pengguna LTS tidak valid.']);
                    }

                    app(CompetitionGroupService::class)->delete($record, $actor);
                    $this->redirect(CompetitionGroupResource::getUrl('index'));
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof CompetitionGroup) {
            throw ValidationException::withMessages(['group' => 'Jenis data grup tidak valid.']);
        }

        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser) {
            throw ValidationException::withMessages(['actor' => 'Pengguna LTS tidak valid.']);
        }

        return app(CompetitionGroupService::class)->update(
            $record,
            $data['name'],
            null,
            $record->sort_order,
            $actor,
        );
    }

    protected function getFormActions(): array
    {
        return $this->record instanceof CompetitionGroup && CompetitionGroupResource::canEdit($this->record)
            ? parent::getFormActions()
            : [];
    }
}
