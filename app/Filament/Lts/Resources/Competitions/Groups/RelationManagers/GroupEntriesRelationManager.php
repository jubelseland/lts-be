<?php

namespace App\Filament\Lts\Resources\Competitions\Groups\RelationManagers;

use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Competitions\Groups\CompetitionGroupResource;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionGroupEntry;
use App\Models\LtsUser;
use App\Services\CompetitionGroupService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class GroupEntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'groupEntries';

    public function isReadOnly(): bool
    {
        return ! auth('lts')->user()?->hasPermission('competitions.manage')
            || $this->ownerGroup()->category->competition->status !== CompetitionStatus::Registration;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('entry.participant_label')->label('Tim - SSB')->state(fn ($record): string => $record->entry->participantLabel()),
                TextColumn::make('seed_number')->label('Unggulan')->placeholder('—')->sortable(),
                TextColumn::make('sort_order')->label('Urutan')->sortable(),
            ])
            ->headerActions([
                Action::make('assignEntry')
                    ->label('Tetapkan peserta')
                    ->schema([
                        Select::make('competition_entry_id')
                            ->label('Peserta disetujui')
                            ->required()
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => $this->eligibleEntryOptions($search))
                            ->getOptionLabelUsing(fn (?string $value): ?string => $value ? $this->eligibleEntryLabel($value) : null),
                        TextInput::make('seed_number')->label('Nomor unggulan (opsional)')->numeric()->integer()->minValue(1),
                        TextInput::make('sort_order')->label('Urutan tampil')->numeric()->integer()->minValue(0)->default(0)->required(),
                    ])
                    ->visible(fn (): bool => ! $this->isReadOnly() && CompetitionGroupResource::canEdit($this->ownerGroup()))
                    ->action(function (array $data): CompetitionGroupEntry {
                        $actor = $this->ltsActor();

                        return app(CompetitionGroupService::class)->assign(
                            $this->ownerGroup(),
                            CompetitionEntry::query()->whereKey((string) $data['competition_entry_id'])->firstOrFail(),
                            isset($data['seed_number']) ? (int) $data['seed_number'] : null,
                            $actor,
                            (int) $data['sort_order'],
                        );
                    }),
            ])
            ->recordActions([
                Action::make('editAssignment')
                    ->label('Ubah unggulan/urutan')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->schema([
                        TextInput::make('seed_number')->label('Nomor unggulan (opsional)')->numeric()->integer()->minValue(1),
                        TextInput::make('sort_order')->label('Urutan tampil')->numeric()->integer()->minValue(0)->required(),
                    ])
                    ->fillForm(fn (CompetitionGroupEntry $record): array => [
                        'seed_number' => $record->seed_number,
                        'sort_order' => $record->sort_order,
                    ])
                    ->visible(fn (): bool => ! $this->isReadOnly())
                    ->action(fn (array $data, CompetitionGroupEntry $record): CompetitionGroupEntry => app(CompetitionGroupService::class)->updateAssignment(
                        $record,
                        isset($data['seed_number']) ? (int) $data['seed_number'] : null,
                        (int) $data['sort_order'],
                        $this->ltsActor(),
                    )),
                Action::make('removeAssignment')
                    ->label('Lepas peserta')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Peserta tetap tercatat sebagai pendaftaran kompetisi, tetapi tidak lagi berada di grup ini.')
                    ->visible(fn (): bool => ! $this->isReadOnly())
                    ->action(function (CompetitionGroupEntry $record): void {
                        app(CompetitionGroupService::class)->removeAssignment($record, $this->ltsActor());
                    }),
            ])
            ->emptyStateHeading('Belum ada peserta dalam grup')
            ->emptyStateDescription('Tetapkan peserta yang sudah disetujui selama masa pendaftaran.');
    }

    /** @return array<string, string> */
    private function eligibleEntryOptions(string $search): array
    {
        $categoryId = $this->ownerGroup()->competition_category_id;

        return CompetitionEntry::query()
            ->approved()
            ->where('competition_category_id', $categoryId)
            ->whereDoesntHave('groupAssignment')
            ->where(fn (Builder $query): Builder => $query
                ->where('display_name', 'like', '%' . addcslashes($search, '%_') . '%')
                ->orWhereHas('tournamentTeam', fn (Builder $teamQuery): Builder => $teamQuery->where('name', 'like', '%' . addcslashes($search, '%_') . '%')))
            ->with(['tenant', 'tournamentTeam'])
            ->orderBy('display_name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (CompetitionEntry $entry): array => [
                $entry->getKey() => $entry->participantLabel(),
            ])->all();
    }

    private function eligibleEntryLabel(string $entryId): ?string
    {
        $entry = CompetitionEntry::query()
            ->approved()
            ->whereDoesntHave('groupAssignment')
            ->with(['tenant', 'tournamentTeam'])
            ->whereKey($entryId)
            ->first();

        return $entry?->participantLabel();
    }

    private function ltsActor(): LtsUser
    {
        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser) {
            throw ValidationException::withMessages(['actor' => 'Pengguna LTS tidak valid.']);
        }

        return $actor;
    }

    private function ownerGroup(): CompetitionGroup
    {
        $owner = $this->getOwnerRecord();

        if (! $owner instanceof CompetitionGroup) {
            throw ValidationException::withMessages(['group' => 'Jenis data grup tidak valid.']);
        }

        return $owner;
    }
}
