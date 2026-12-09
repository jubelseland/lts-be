<?php

namespace App\Filament\Lts\Resources\Competitions\Tables;

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\Competitions\CompetitionResource;
use App\Models\Competition;
use App\Services\CompetitionLifecycleService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class CompetitionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Kompetisi')->searchable()->sortable()->wrap(),
                TextColumn::make('season_label')->label('Musim')->placeholder('—')->searchable(),
                IconColumn::make('is_featured')->label('Unggulan')->boolean()->trueIcon(Heroicon::Star)->falseIcon(Heroicon::OutlinedStar)->trueColor('warning')->falseColor('gray'),
                TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn (CompetitionType $state): string => $state->getLabel())->color('info'),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn (CompetitionStatus $state): string => $state->getLabel())->color(fn (CompetitionStatus $state): string => $state->getColor()),
                TextColumn::make('region.name')->label('Wilayah LTS')->placeholder('Pusat')->sortable(),
                TextColumn::make('zone.name')->label('Zona LTS')->placeholder('—')->sortable(),
                TextColumn::make('starts_on')->label('Mulai')->date('d M Y')->sortable(),
                TextColumn::make('ends_on')->label('Selesai')->date('d M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')->label('Jenis')->options(CompetitionType::class),
                SelectFilter::make('status')->label('Status')->options(CompetitionStatus::class),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (Competition $record): bool => CompetitionResource::canEdit($record)),
                ActionGroup::make([
                    self::toggleFeaturedAction(),
                    self::advanceStatusAction(),
                    self::cancelStatusAction(),
                ])->label('Aksi')->icon(Heroicon::EllipsisVertical),
            ])
            ->emptyStateHeading('Belum ada kompetisi')
            ->emptyStateDescription('Buat kompetisi untuk menentukan jenis, periode, cakupan, dan kategori.')
            ->defaultSort('starts_on');
    }

    public static function toggleFeaturedAction(): Action
    {
        return Action::make('toggleFeatured')
            ->label(fn (Competition $record): string => $record->is_featured ? 'Cabut unggulan' : 'Jadikan unggulan')
            ->icon(fn (Competition $record): Heroicon => $record->is_featured ? Heroicon::OutlinedStar : Heroicon::Star)
            ->color('warning')
            ->visible(fn (Competition $record): bool => CompetitionResource::canEdit($record))
            ->requiresConfirmation()
            ->modalHeading(fn (Competition $record): string => $record->is_featured ? 'Cabut status unggulan?' : 'Jadikan kompetisi unggulan?')
            ->modalDescription(function (Competition $record): string {
                if ($record->is_featured) {
                    return 'Halaman publik Kompetisi akan menampilkan kompetisi terbaru sebagai kartu utama.';
                }

                $currentFeatured = Competition::query()->where('is_featured', true)->value('name');

                return $currentFeatured
                    ? "Hanya satu kompetisi yang bisa unggulan. \"{$currentFeatured}\" akan digantikan oleh kompetisi ini."
                    : 'Kompetisi ini akan tampil sebagai kartu utama di halaman publik Kompetisi.';
            })
            ->modalSubmitActionLabel('Ya, lanjutkan')
            ->action(function (Competition $record): void {
                abort_unless(CompetitionResource::canEdit($record), 403);

                $record->update(['is_featured' => ! $record->is_featured]);

                Notification::make()
                    ->title($record->is_featured ? 'Kompetisi dijadikan unggulan' : 'Status unggulan dicabut')
                    ->success()
                    ->send();
            });
    }

    public static function advanceStatusAction(): Action
    {
        return Action::make('advanceStatus')
            ->label(fn (Competition $record): string => 'Lanjut ke ' . $record->status->nextStep()?->getLabel())
            ->icon(Heroicon::OutlinedArrowRight)
            ->color('primary')
            ->visible(fn (Competition $record): bool => CompetitionResource::canEdit($record) && $record->status->nextStep() !== null)
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor('warning')
            ->modalHeading(fn (Competition $record): string => 'Lanjut ke ' . $record->status->nextStep()?->getLabel() . '?')
            ->modalDescription(fn (Competition $record): string => 'Status langsung berubah menjadi ' . $record->status->nextStep()?->getLabel()
                . ' dan tidak dapat dikembalikan ke ' . $record->status->getLabel() . ' atau tahap sebelumnya.')
            ->modalSubmitActionLabel('Ya, lanjutkan')
            ->modalCancelActionLabel('Kembali')
            ->action(function (Competition $record): void {
                $next = $record->status->nextStep();

                if ($next !== null) {
                    self::changeStatus($record, $next);
                }
            });
    }

    public static function cancelStatusAction(): Action
    {
        return Action::make('cancelStatus')
            ->label('Batalkan kompetisi')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Competition $record): bool => CompetitionResource::canEdit($record) && $record->status->canTransitionTo(CompetitionStatus::Cancelled))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalHeading('Batalkan kompetisi?')
            ->modalDescription('Status Dibatalkan bersifat final. Kompetisi tidak dapat dilanjutkan atau dikembalikan ke Draf maupun tahap sebelumnya.')
            ->modalSubmitActionLabel('Ya, batalkan kompetisi')
            ->modalCancelActionLabel('Kembali')
            ->action(fn (Competition $record) => self::changeStatus($record, CompetitionStatus::Cancelled));
    }

    private static function changeStatus(Competition $record, CompetitionStatus $target): void
    {
        abort_unless(CompetitionResource::canEdit($record), 403);

        try {
            $updated = app(CompetitionLifecycleService::class)->transition($record, $target);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Status belum bisa diubah')
                ->body(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('Status kompetisi diubah menjadi ' . $updated->status->getLabel())
            ->success()
            ->send();
    }
}
