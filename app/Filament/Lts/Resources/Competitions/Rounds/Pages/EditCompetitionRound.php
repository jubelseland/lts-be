<?php

namespace App\Filament\Lts\Resources\Competitions\Rounds\Pages;

use App\Filament\Lts\Resources\Competitions\Rounds\CompetitionRoundResource;
use App\Models\CompetitionRound;
use App\Models\LtsUser;
use App\Services\CompetitionRoundService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCompetitionRound extends EditRecord
{
    protected static string $resource = CompetitionRoundResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            Action::make('delete')
                ->label('Hapus babak')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (CompetitionRound $record): bool => CompetitionRoundResource::canDelete($record))
                ->action(function (CompetitionRound $record): void {
                    $actor = auth('lts')->user();

                    if (! $actor instanceof LtsUser) {
                        throw ValidationException::withMessages(['actor' => 'Pengguna LTS tidak valid.']);
                    }

                    app(CompetitionRoundService::class)->delete($record, $actor);
                    $this->redirect(CompetitionRoundResource::getUrl('index'));
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof CompetitionRound) {
            throw ValidationException::withMessages(['round' => 'Jenis data babak tidak valid.']);
        }

        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser) {
            throw ValidationException::withMessages(['actor' => 'Pengguna LTS tidak valid.']);
        }

        return app(CompetitionRoundService::class)->update(
            $record,
            $record->category,
            $data['name'],
            null,
            $record->kind,
            $record->sort_order,
            null,
            $actor,
        );
    }

    protected function getFormActions(): array
    {
        return $this->record instanceof CompetitionRound && CompetitionRoundResource::canEdit($this->record)
            ? parent::getFormActions()
            : [];
    }
}
