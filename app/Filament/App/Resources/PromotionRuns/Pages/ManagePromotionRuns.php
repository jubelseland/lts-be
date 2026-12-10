<?php

namespace App\Filament\App\Resources\PromotionRuns\Pages;

use App\Actions\Promotion\ExecutePromotion;
use App\Actions\Promotion\PreviewPromotion;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\PromotionRuns\PromotionRunResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;

class ManagePromotionRuns extends ManageTenantRecords
{
    protected static string $resource = PromotionRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('previewPromotion')
                ->label('Preview kenaikan')
                ->modalHeading('Preview kenaikan siswa')
                ->modalDescription('Periksa jalur perpindahan siswa sebelum kenaikan dijalankan. Preview ini tidak mengubah data.')
                ->modalSubmitActionLabel('Tampilkan preview')
                ->schema(PromotionRunResource::previewFormComponents())
                ->visible(fn (): bool => $this->can('promotion.preview'))
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);

                    $preview = app(PreviewPromotion::class)($user, $data);
                    $ready = count(array_filter($preview, fn (array $row): bool => $row['status'] !== 'skipped'));
                    $skipped = count($preview) - $ready;
                    $routes = collect($preview)
                        ->filter(fn (array $row): bool => $row['status'] !== 'skipped')
                        ->groupBy(fn (array $row): string => $this->previewRouteLabel($row))
                        ->map(fn (Collection $rows, string $route): string => "{$rows->count()} siswa: {$route}")
                        ->values();
                    $body = $routes->isEmpty()
                        ? 'Tidak ada siswa yang siap naik berdasarkan Jalur Kenaikan Tim aktif.'
                        : $routes->take(8)->implode("\n");

                    if ($routes->count() > 8) {
                        $body .= "\nDan " . ($routes->count() - 8) . ' jalur lainnya.';
                    }

                    if ($skipped > 0) {
                        $body .= "\n\n{$skipped} siswa tidak ikut naik karena belum memiliki tujuan kenaikan yang valid.";
                    }

                    Notification::make()
                        ->info()
                        ->title("Preview selesai: {$ready} siswa siap naik")
                        ->body($body)
                        ->persistent()
                        ->send();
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

    /** @param array<string, mixed> $row */
    private function previewRouteLabel(array $row): string
    {
        $from = ($row['from_squad_name'] ?? 'Tim asal tidak diketahui')
            . ' (' . ($row['from_age_class'] ?? 'Age Class belum diatur') . ')';
        $to = ($row['to_squad_name'] ?? 'Tim tujuan tidak diketahui')
            . ' (' . ($row['to_age_class'] ?? 'Age Class belum diatur') . ')';

        return $from . ' → ' . $to;
    }
}
