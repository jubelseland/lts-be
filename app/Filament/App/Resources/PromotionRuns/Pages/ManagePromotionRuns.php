<?php

namespace App\Filament\App\Resources\PromotionRuns\Pages;

use App\Actions\Promotion\ExecutePromotion;
use App\Actions\Promotion\PreviewPromotion;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\PromotionRuns\PromotionRunResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class ManagePromotionRuns extends ManageTenantRecords
{
    protected static string $resource = PromotionRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('previewPromotion')
                ->label('Preview kenaikan')
                ->schema(PromotionRunResource::previewFormComponents())
                ->visible(fn (): bool => $this->can('promotion.preview'))
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);

                    $preview = app(PreviewPromotion::class)($user, $data);
                    $ready = count(array_filter($preview, fn (array $row): bool => $row['status'] !== 'skipped'));
                    Notification::make()->info()->title("Preview selesai: {$ready} siswa siap dipromosikan")->send();
                }),
            Action::make('executePromotion')
                ->label('Jalankan kenaikan manual')
                ->modalDescription('Gunakan hanya untuk pengecualian atau koreksi. Kenaikan normal dijalankan otomatis setiap 1 Januari berdasarkan Jalur Kenaikan Tim.')
                ->color('success')
                ->requiresConfirmation()
                ->schema(PromotionRunResource::executeFormComponents())
                ->visible(fn (): bool => $this->can('promotion.execute'))
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);

                    $run = app(ExecutePromotion::class)($user, $data);
                    Notification::make()->success()->title("Promotion selesai: {$run->promoted_count} siswa")->send();
                }),
        ];
    }

    private function can(string $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission($permission));
    }
}
