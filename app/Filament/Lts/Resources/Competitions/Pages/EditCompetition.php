<?php

namespace App\Filament\Lts\Resources\Competitions\Pages;

use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Competitions\CompetitionResource;
use App\Models\Competition;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionZoneScopeService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;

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

    public function advanceStatusAction(): Action
    {
        return Action::make('advanceStatus')
            ->label('Lanjut')
            ->color('primary')
            ->icon(Heroicon::OutlinedArrowRight)
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor('warning')
            ->modalHeading(fn (): string => 'Lanjut ke ' . ($this->nextCompetitionStatus()?->getLabel() ?? 'tahap berikutnya') . '?')
            ->modalDescription(fn (): string => 'Status kompetisi langsung berubah menjadi ' . ($this->nextCompetitionStatus()?->getLabel() ?? 'tahap berikutnya')
                . ' dan tidak dapat dikembalikan ke ' . $this->getRecord()->status->getLabel() . ' atau tahap sebelumnya.')
            ->modalSubmitActionLabel('Ya, lanjutkan')
            ->modalCancelActionLabel('Kembali')
            ->action(function (Action $action): void {
                $next = $this->nextCompetitionStatus();

                if ($next === null) {
                    return;
                }

                $this->changeCompetitionStatus($next, $action);
            });
    }

    public function cancelStatusAction(): Action
    {
        return Action::make('cancelStatus')
            ->label('Batalkan kompetisi')
            ->color('danger')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalHeading('Batalkan kompetisi?')
            ->modalDescription('Status Dibatalkan bersifat final. Kompetisi tidak dapat dilanjutkan atau dikembalikan ke Draf maupun tahap sebelumnya.')
            ->modalSubmitActionLabel('Ya, batalkan kompetisi')
            ->modalCancelActionLabel('Kembali')
            ->action(fn (Action $action) => $this->changeCompetitionStatus(CompetitionStatus::Cancelled, $action));
    }

    private function nextCompetitionStatus(): ?CompetitionStatus
    {
        return $this->getRecord()->status->nextStep();
    }

    private function changeCompetitionStatus(CompetitionStatus $target, Action $action): void
    {
        abort_unless(CompetitionResource::canEdit($this->getRecord()), 403);

        try {
            $record = app(CompetitionLifecycleService::class)->transition($this->getRecord(), $target);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Status belum bisa diubah')
                ->body(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            return;
        }

        $this->record = $record;
        $this->refreshFormData(['status']);

        Notification::make()
            ->title('Status kompetisi diubah menjadi ' . $record->status->getLabel())
            ->success()
            ->send();

        if (! collect(CompetitionStatus::cases())->contains(fn (CompetitionStatus $status): bool => $record->status->canTransitionTo($status))) {
            $action->cancelParentActions();
        }
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('transition')
            ->label('Ubah status')
            ->modalHeading('Ubah status kompetisi')
            ->modalDescription('Pindah tahap satu per satu. Status langsung berubah saat Anda menekan tombol lanjut.')
            ->modalContent(fn (Competition $record): View => view('filament.lts.resources.competitions.status-stepper', ['competition' => $record]))
            ->modalSubmitAction(false)
            ->registerModalActions([$this->advanceStatusAction(), $this->cancelStatusAction()])
            ->modalCancelActionLabel('Tutup')
            ->visible(fn (Competition $record): bool => CompetitionResource::canEdit($record) && collect(CompetitionStatus::cases())
                ->contains(fn (CompetitionStatus $status): bool => $record->status->canTransitionTo($status))),
        ];
    }
}
