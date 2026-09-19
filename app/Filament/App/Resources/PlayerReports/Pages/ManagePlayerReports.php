<?php

namespace App\Filament\App\Resources\PlayerReports\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\PlayerReports\PlayerReportResource;
use App\Models\User;
use App\Services\PlayerReportService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class ManagePlayerReports extends ManageTenantRecords
{
    protected static string $resource = PlayerReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createReport')
                ->label('Upload Rapor')
                ->schema(PlayerReportResource::formComponents())
                ->visible(fn (): bool => PlayerReportResource::canCreate())
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);
                    app(PlayerReportService::class)->create($user, $data);
                    Notification::make()->success()->title('Rapor berhasil diunggah')->send();
                }),
        ];
    }
}
