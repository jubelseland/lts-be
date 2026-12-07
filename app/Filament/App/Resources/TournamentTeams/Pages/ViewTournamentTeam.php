<?php

namespace App\Filament\App\Resources\TournamentTeams\Pages;

use App\Filament\App\Resources\TournamentTeams\TournamentTeamResource;
use App\Models\TournamentTeam;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewTournamentTeam extends ViewRecord
{
    protected static string $resource = TournamentTeamResource::class;

    public function getTitle(): string
    {
        return 'Kelola Roster · ' . $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Kembali ke daftar')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(TournamentTeamResource::getUrl('index')),
            EditAction::make()
                ->label('Ubah tim')
                ->mutateDataUsing(function (array $data, TournamentTeam $record): array {
                    if (! $record->competitionEntries()->exists()) {
                        $data['squad_id'] = null;
                    }

                    return $data;
                })
                ->visible(fn (): bool => TournamentTeamResource::canEdit($this->getRecord())),
        ];
    }
}
