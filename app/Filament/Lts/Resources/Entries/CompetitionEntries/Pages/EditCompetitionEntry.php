<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Tables\CompetitionEntriesTable;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionPayment;
use App\Models\LtsUser;
use App\Models\TournamentTeam;
use App\Services\CompetitionEntryLifecycleService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCompetitionEntry extends EditRecord
{
    protected static string $resource = CompetitionEntryResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        abort_unless($record instanceof CompetitionEntry, 404);
        $data['competition_id'] = $record->category->competition_id;
        $data['tournament_team_id'] = $record->tournament_team_id;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof CompetitionEntry) {
            throw ValidationException::withMessages(['entry' => 'Jenis pendaftaran tidak valid.']);
        }

        return app(CompetitionEntryLifecycleService::class)->updateTeamDraft(
            $record,
            Competition::query()->whereKey($data['competition_id'])->firstOrFail(),
            CompetitionCategory::query()->whereKey($data['competition_category_id'])->firstOrFail(),
            TournamentTeam::query()->whereKey($data['tournament_team_id'])->firstOrFail(),
            $data['admin_notes'] ?? null,
        );
    }

    protected function getFormActions(): array
    {
        $record = $this->getRecord();

        return $record instanceof CompetitionEntry && $record->status === CompetitionEntryStatus::Draft
            ? parent::getFormActions()
            : [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('submit')
                ->label('Ajukan pendaftaran')
                ->requiresConfirmation()
                ->modalHeading('Ajukan pendaftaran ini?')
                ->modalDescription('Tim turnamen beserta roster siswa akan dikirim untuk ditinjau.')
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record) && $record->status === CompetitionEntryStatus::Draft)
                ->after(fn () => $this->refreshAfterLifecycleChange('Pendaftaran diajukan'))
                ->action(fn (Action $action, CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle): ?CompetitionEntry => CompetitionEntriesTable::guardLifecycle($action, fn (): CompetitionEntry => $lifecycle->submit($record, $this->ltsActor()))),
            Action::make('accept')
                ->label('Terima')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Terima pendaftaran ini?')
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record)
                    && in_array($record->status, [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview], true))
                ->after(fn () => $this->refreshAfterLifecycleChange('Pendaftaran diterima'))
                ->action(function (Action $action, CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle): ?CompetitionEntry {
                    $hasPendingProof = $record->invoice?->payments?->contains(
                        fn (CompetitionPayment $payment): bool => $payment->status === CompetitionPaymentStatus::PendingVerification,
                    ) ?? false;

                    return CompetitionEntriesTable::guardLifecycle($action, fn (): CompetitionEntry => $hasPendingProof
                        ? $lifecycle->approveWithPaymentProof($record, $this->ltsActor())
                        : $lifecycle->approve($record, $this->ltsActor()));
                }),
            Action::make('reject')
                ->label('Tolak')
                ->color('danger')
                ->schema([
                    Textarea::make('reason')->label('Alasan penolakan')->required()->maxLength(10000),
                ])
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record)
                    && in_array($record->status, [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview], true))
                ->after(fn () => $this->refreshAfterLifecycleChange('Pendaftaran ditolak'))
                ->action(fn (Action $action, CompetitionEntry $record, array $data, CompetitionEntryLifecycleService $lifecycle): ?CompetitionEntry => CompetitionEntriesTable::guardLifecycle($action, fn (): CompetitionEntry => $lifecycle->reject($record, $this->ltsActor(), $data['reason']))),
            Action::make('withdraw')
                ->label('Tarik pendaftaran')
                ->color('gray')
                ->schema([
                    Textarea::make('reason')->label('Alasan penarikan')->required()->maxLength(10000),
                ])
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record)
                    && $record->status === CompetitionEntryStatus::Approved
                    && $record->competition->status === CompetitionStatus::Registration
                    && ! app(CompetitionEntryLifecycleService::class)->canBeDisqualified($record))
                ->after(fn () => $this->refreshAfterLifecycleChange('Pendaftaran ditarik'))
                ->action(fn (Action $action, CompetitionEntry $record, array $data, CompetitionEntryLifecycleService $lifecycle): ?CompetitionEntry => CompetitionEntriesTable::guardLifecycle($action, fn (): CompetitionEntry => $lifecycle->withdraw($record, $this->ltsActor(), $data['reason']))),
            Action::make('disqualify')
                ->label('Diskualifikasi')
                ->color('danger')
                ->outlined()
                ->icon(Heroicon::OutlinedNoSymbol)
                ->modalHeading('Diskualifikasi peserta ini?')
                ->modalDescription('Peserta akan dikeluarkan dari kompetisi. Pertandingan yang belum dimainkan dimenangkan lawan (WO 3-0) dan lawan di bagan otomatis lolos ke babak berikutnya. Hasil pertandingan yang sudah selesai tetap tercatat, namun klasemen liga tidak lagi menghitung peserta ini. Tindakan ini tidak dapat dibatalkan.')
                ->schema([
                    Textarea::make('reason')->label('Alasan diskualifikasi')->required()->maxLength(10000),
                ])
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record)
                    && app(CompetitionEntryLifecycleService::class)->canBeDisqualified($record))
                ->after(fn () => $this->refreshAfterLifecycleChange('Peserta didiskualifikasi'))
                ->action(fn (Action $action, CompetitionEntry $record, array $data, CompetitionEntryLifecycleService $lifecycle): ?CompetitionEntry => CompetitionEntriesTable::guardLifecycle($action, fn (): CompetitionEntry => $lifecycle->disqualify($record, $this->ltsActor(), $data['reason']))),
        ];
    }

    private function refreshAfterLifecycleChange(string $title): void
    {
        Notification::make()->success()->title($title)->send();

        $this->redirect(CompetitionEntryResource::getUrl('edit', ['record' => $this->getRecord()]), navigate: true);
    }

    private function ltsActor(): LtsUser
    {
        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser) {
            throw ValidationException::withMessages(['actor' => 'Akun LTS aktif diperlukan untuk memproses pendaftaran.']);
        }

        return $actor;
    }
}
