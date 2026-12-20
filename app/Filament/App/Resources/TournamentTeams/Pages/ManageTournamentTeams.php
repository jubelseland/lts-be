<?php

namespace App\Filament\App\Resources\TournamentTeams\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\TournamentTeams\TournamentTeamResource;
use App\Filament\App\Widgets\TournamentTeamSummaryStats;
use App\Models\TournamentTeam;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ManageTournamentTeams extends ManageTenantRecords
{
    protected static string $resource = TournamentTeamResource::class;

    public function getSubheading(): string | Htmlable | null
    {
        return 'Tim kompetisi adalah susunan pemain satu kelompok usia yang akan didaftarkan ke kompetisi resmi Liga TopSkor.';
    }

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [TournamentTeamSummaryStats::class];
    }

    public function getHeaderWidgetsColumns(): int
    {
        return 1;
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat Tim Kompetisi')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Buat Tim Kompetisi')
                ->modalDescription('Setelah tim dibuat, Anda langsung diarahkan untuk menambahkan pemain.')
                ->modalSubmitActionLabel('Buat dan tambah pemain')
                ->createAnotherAction(fn ($action) => $action->label('Buat dan buat tim lain'))
                ->forceRenderAfterCreateAnother()
                ->successNotificationTitle(fn (array $arguments): string => ($arguments['another'] ?? false)
                    ? 'Tim kompetisi dibuat. Silakan isi tim berikutnya.'
                    : 'Tim kompetisi dibuat. Sekarang tambahkan pemainnya.')
                ->mutateDataUsing(function (array $data): array {
                    $user = auth()->user();

                    return $user instanceof User
                        ? [...$data, 'tenant_id' => $user->tenant_id]
                        : $data;
                })
                ->successRedirectUrl(fn (TournamentTeam $record): string => TournamentTeamResource::getUrl('view', ['record' => $record]))
                ->visible(fn (): bool => TournamentTeamResource::canCreate()),
        ];
    }
}
