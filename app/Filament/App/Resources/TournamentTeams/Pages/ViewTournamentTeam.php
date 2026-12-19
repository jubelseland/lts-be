<?php

namespace App\Filament\App\Resources\TournamentTeams\Pages;

use App\Enums\TournamentTeamReadinessState;
use App\Filament\App\Pages\AvailableCompetitions;
use App\Filament\App\Resources\TournamentTeams\TournamentTeamResource;
use App\Models\TournamentTeam;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\On;

class ViewTournamentTeam extends ViewRecord
{
    protected static string $resource = TournamentTeamResource::class;

    public function getTitle(): string
    {
        return 'Daftar Pemain · ' . $this->getRecord()->name;
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Tambahkan pemain ke tim ini, lengkapi nomor punggung dan posisinya, lalu daftarkan tim di menu Kompetisi Tersedia.';
    }

    #[On('tournament-roster-changed')]
    public function refreshTeamSummary(): void
    {
        TournamentTeamResource::forgetReadiness($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Kembali ke daftar')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(TournamentTeamResource::getUrl('index')),
            Action::make('registerToCompetition')
                ->label('Daftarkan ke Kompetisi')
                ->icon(Heroicon::OutlinedTrophy)
                ->color('success')
                ->url(fn (): string => AvailableCompetitions::getUrl())
                ->visible(fn (): bool => AvailableCompetitions::canAccess()
                    && TournamentTeamResource::readiness($this->getRecord())['state'] === TournamentTeamReadinessState::Ready),
            EditAction::make()
                ->label('Ubah Tim')
                ->modalHeading('Ubah Tim Kompetisi')
                ->successNotificationTitle('Tim kompetisi diperbarui')
                ->mutateDataUsing(function (array $data, TournamentTeam $record): array {
                    if (! $record->competitionEntries()->exists()) {
                        $data['squad_id'] = null;
                    }

                    return $data;
                })
                ->visible(fn (): bool => TournamentTeamResource::canEdit($this->getRecord())),
            TournamentTeamResource::deleteAction()
                ->label('Hapus Tim')
                ->successRedirectUrl(TournamentTeamResource::getUrl('index')),
        ];
    }
}
