<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\LtsUser;
use App\Models\TournamentTeam;
use App\Services\CompetitionEntryLifecycleService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\EditRecord;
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
                ->action(fn (CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry => $lifecycle->submit($record, $this->ltsActor())),
            Action::make('startReview')
                ->label('Mulai tinjau')
                ->requiresConfirmation()
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record) && $record->status === CompetitionEntryStatus::Submitted)
                ->action(fn (CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry => $lifecycle->startReview($record)),
            Action::make('approve')
                ->label('Setujui')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Setujui peserta ini?')
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record) && $record->status === CompetitionEntryStatus::UnderReview)
                ->action(fn (CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry => $lifecycle->approve($record, $this->ltsActor())),
            Action::make('reject')
                ->label('Tolak')
                ->color('danger')
                ->schema([
                    Textarea::make('reason')->label('Alasan penolakan')->required()->maxLength(10000),
                ])
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record) && $record->status === CompetitionEntryStatus::UnderReview)
                ->action(fn (CompetitionEntry $record, array $data, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry => $lifecycle->reject($record, $this->ltsActor(), $data['reason'])),
            Action::make('withdraw')
                ->label('Tarik pendaftaran')
                ->color('gray')
                ->schema([
                    Textarea::make('reason')->label('Alasan penarikan')->required()->maxLength(10000),
                ])
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record)
                    && $record->status->canTransitionTo(CompetitionEntryStatus::Withdrawn)
                    && ($record->status !== CompetitionEntryStatus::Approved || $record->competition->status === CompetitionStatus::Registration))
                ->action(fn (CompetitionEntry $record, array $data, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry => $lifecycle->withdraw($record, $this->ltsActor(), $data['reason'])),
        ];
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
