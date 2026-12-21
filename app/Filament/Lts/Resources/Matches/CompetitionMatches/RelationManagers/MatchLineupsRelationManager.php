<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\RelationManagers;

use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchLineupRole;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Models\MatchLineup;
use App\Services\MatchLineupService;
use App\Support\MatchResultFormSupport;
use App\Support\NotificationBody;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class MatchLineupsRelationManager extends RelationManager
{
    protected static string $relationship = 'lineups';

    protected static ?string $title = 'Susunan Pemain';

    public function isReadOnly(): bool
    {
        return ! $this->canManageLineups();
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('Semua tim')];

        foreach (['home' => $this->ownerMatch()->homeEntry, 'away' => $this->ownerMatch()->awayEntry] as $side => $entry) {
            if ($entry === null) {
                continue;
            }

            $tabs[$side] = Tab::make($entry->display_name)
                ->badge(fn (): string => $this->lineupSummary($entry))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('competition_entry_id', $entry->getKey()));
        }

        return $tabs;
    }

    private function lineupSummary(CompetitionEntry $entry): string
    {
        $roles = MatchLineup::query()
            ->where('competition_match_id', $this->ownerMatch()->getKey())
            ->whereHas('roster', fn ($query) => $query->where('competition_entry_id', $entry->getKey()))
            ->get()
            ->countBy(fn (MatchLineup $lineup): string => $lineup->role->value);

        return $roles->get(MatchLineupRole::Starter->value, 0) . ' inti · ' . $roles->get(MatchLineupRole::Substitute->value, 0) . ' cadangan';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => CompetitionRoster::query()
                ->verified()
                ->whereIn('competition_entry_id', $this->participantIds())
                ->with([
                    'student',
                    'entry.tenant',
                    'entry.tournamentTeam',
                    'matchLineups' => fn ($query) => $query->where('competition_match_id', $this->ownerMatch()->getKey()),
                ]))
            ->columns([
                TextColumn::make('entry_name')->label('Tim - SSB')->state(fn (CompetitionRoster $record): string => $record->entry->participantLabel())->wrap(),
                TextColumn::make('student.name')->label('Siswa')->state(fn (CompetitionRoster $record): string => $record->studentName())->searchable(),
                TextColumn::make('jersey_number')->label('No. punggung')->placeholder('—')->sortable(),
                TextColumn::make('lineup_role')->label('Peran')->badge()
                    ->state(fn (CompetitionRoster $record): string => self::lineupOf($record)?->role->getLabel() ?? 'Belum masuk susunan')
                    ->color(fn (CompetitionRoster $record): string => self::lineupOf($record) === null ? 'gray' : 'success'),
                IconColumn::make('lineup_captain')->label('Kapten')->boolean()
                    ->state(fn (CompetitionRoster $record): bool => self::lineupOf($record)?->is_captain === true),
                TextColumn::make('lineup_order')->label('Urutan')->placeholder('—')
                    ->state(fn (CompetitionRoster $record): ?int => self::lineupOf($record)?->sort_order),
            ])
            ->headerActions([
                Action::make('autoFillLineup')
                    ->label('Isi otomatis')
                    ->icon(Heroicon::OutlinedSparkles)
                    ->color('gray')
                    ->modalHeading('Isi susunan otomatis dari roster')
                    ->modalDescription('Untuk masing-masing tim: pemain bernomor punggung terkecil menjadi Starter, sisanya Cadangan, dan Starter bernomor terkecil menjadi kapten. Setelah itu susunan masih bisa diubah.')
                    ->modalSubmitActionLabel('Isi susunan')
                    ->schema([
                        TextInput::make('starters')->label('Jumlah Starter per tim')->numeric()->integer()->minValue(1)->maxValue(MatchLineupService::MAX_STARTERS)
                            ->default(MatchLineupService::DEFAULT_STARTERS)->required(),
                        Toggle::make('replace_existing')->label('Timpa susunan yang sudah ada')
                            ->helperText('Mati: hanya pemain yang belum ada di susunan yang ditambahkan. Menyala: susunan lama dihapus dan dibuat ulang.')
                            ->default(false),
                    ])
                    ->visible(fn (): bool => $this->canAccessLineups())
                    ->disabled(fn (): bool => ! $this->canManageLineups())
                    ->tooltip(fn (): ?string => $this->lineupLockedReason())
                    ->action(function (array $data, MatchLineupService $service): void {
                        try {
                            $added = $service->autoFill(
                                $this->ownerMatch(),
                                $this->ltsActor(),
                                (int) $data['starters'],
                                (bool) ($data['replace_existing'] ?? false),
                            );
                        } catch (ValidationException $exception) {
                            MatchResultFormSupport::throwWithNotification($exception, 'Susunan belum bisa diisi');
                        }

                        Notification::make()
                            ->title($added > 0 ? "{$added} pemain ditambahkan ke susunan" : 'Tidak ada pemain baru untuk ditambahkan')
                            ->{$added > 0 ? 'success' : 'warning'}()
                            ->send();
                    }),
                Action::make('addPlayer')
                    ->label('Tambah pemain')
                    ->schema($this->lineupSchema())
                    ->visible(fn (): bool => $this->canAccessLineups())
                    ->disabled(fn (): bool => ! $this->canManageLineups())
                    ->tooltip(fn (): ?string => $this->lineupLockedReason())
                    ->action(function (array $data, MatchLineupService $service): void {
                        $this->saveLineup(fn (): MatchLineup => $service->add(
                            $this->ownerMatch(),
                            CompetitionRoster::query()->whereKey($data['competition_roster_id'])->firstOrFail(),
                            $data['role'],
                            self::isCaptain($data['is_captain'] ?? false),
                            (int) $data['sort_order'],
                            $this->ltsActor(),
                        ), 'Pemain masuk susunan');
                    }),
            ])
            ->recordActions([
                Action::make('addToLineup')
                    ->label('Masukkan ke susunan')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->color('success')
                    ->iconButton()
                    ->tooltip('Masukkan ke susunan')
                    ->schema([
                        Select::make('role')->label('Peran')->options(MatchLineupRole::class)->required(),
                        Select::make('is_captain')->label('Kapten')->options([true => 'Ya', false => 'Tidak'])->default(false)->required(),
                        TextInput::make('sort_order')->label('Urutan')->numeric()->integer()->minValue(0)->default(0)->required(),
                    ])
                    ->visible(fn (CompetitionRoster $record): bool => $this->canManageLineups() && self::lineupOf($record) === null)
                    ->action(function (CompetitionRoster $record, array $data, MatchLineupService $service): void {
                        $this->saveLineup(fn (): MatchLineup => $service->add(
                            $this->ownerMatch(),
                            $record,
                            $data['role'],
                            self::isCaptain($data['is_captain'] ?? false),
                            (int) $data['sort_order'],
                            $this->ltsActor(),
                        ), 'Pemain masuk susunan');
                    }),
                Action::make('editPlayer')
                    ->label('Ubah susunan')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('primary')
                    ->iconButton()
                    ->tooltip('Ubah peran, kapten, dan urutan')
                    ->schema([
                        Select::make('role')->label('Peran')->options(MatchLineupRole::class)->required(),
                        Select::make('is_captain')->label('Kapten')->options([true => 'Ya', false => 'Tidak'])->required(),
                        TextInput::make('sort_order')->label('Urutan')->numeric()->integer()->minValue(0)->required(),
                    ])
                    ->fillForm(fn (CompetitionRoster $record): array => [
                        'role' => self::lineupOf($record)?->role->value,
                        'is_captain' => self::lineupOf($record)?->is_captain,
                        'sort_order' => self::lineupOf($record)?->sort_order,
                    ])
                    ->visible(fn (CompetitionRoster $record): bool => $this->canManageLineups() && self::lineupOf($record) !== null)
                    ->action(function (CompetitionRoster $record, array $data, MatchLineupService $service): void {
                        $this->saveLineup(fn (): MatchLineup => $service->update(
                            self::lineupOf($record) ?? abort(404),
                            $data['role'],
                            self::isCaptain($data['is_captain']),
                            (int) $data['sort_order'],
                            $this->ltsActor(),
                        ), 'Susunan pemain diperbarui');
                    }),
                Action::make('removePlayer')
                    ->label('Keluarkan dari susunan')
                    ->icon(Heroicon::OutlinedUserMinus)
                    ->color('danger')
                    ->iconButton()
                    ->tooltip('Keluarkan dari susunan')
                    ->requiresConfirmation()
                    ->visible(fn (CompetitionRoster $record): bool => $this->canManageLineups() && self::lineupOf($record) !== null)
                    ->action(function (CompetitionRoster $record, MatchLineupService $service): void {
                        $this->saveLineup(fn () => $service->remove(
                            self::lineupOf($record) ?? abort(404),
                            $this->ltsActor(),
                        ), 'Pemain dikeluarkan dari susunan');
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('setStarter')
                    ->label('Jadikan Starter')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (): bool => $this->canAccessLineups())
                    ->disabled(fn (): bool => ! $this->canManageLineups())
                    ->tooltip(fn (): ?string => $this->lineupLockedReason())
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, MatchLineupService $service) => $this->applyRole($records, MatchLineupRole::Starter, $service)),
                BulkAction::make('setSubstitute')
                    ->label('Jadikan Cadangan')
                    ->icon(Heroicon::OutlinedUserGroup)
                    ->color('gray')
                    ->visible(fn (): bool => $this->canAccessLineups())
                    ->disabled(fn (): bool => ! $this->canManageLineups())
                    ->tooltip(fn (): ?string => $this->lineupLockedReason())
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, MatchLineupService $service) => $this->applyRole($records, MatchLineupRole::Substitute, $service)),
                BulkAction::make('removeFromLineup')
                    ->label('Keluarkan dari susunan')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => $this->canAccessLineups())
                    ->disabled(fn (): bool => ! $this->canManageLineups())
                    ->tooltip(fn (): ?string => $this->lineupLockedReason())
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, MatchLineupService $service) => $this->applyRole($records, null, $service)),
            ])
            ->defaultSort('competition_entry_id')
            ->emptyStateHeading('Roster terverifikasi belum tersedia')
            ->emptyStateDescription('Pemain tampil dari roster terverifikasi kedua tim. Peran dan kapten diisi saat pertandingan berstatus Terjadwal.');
    }

    private function saveLineup(Closure $save, string $successTitle): void
    {
        try {
            $save();
        } catch (ValidationException $exception) {
            MatchResultFormSupport::throwWithNotification($exception, 'Susunan belum bisa disimpan');
        }

        Notification::make()->success()->title($successTitle)->send();
    }

    /** @param Collection<int, CompetitionRoster> $records */
    private function applyRole(Collection $records, ?MatchLineupRole $role, MatchLineupService $service): void
    {
        $done = 0;
        $failures = [];

        foreach ($records as $roster) {
            try {
                $service->assignRole($this->ownerMatch(), $roster, $role, $this->ltsActor());
                $done++;
            } catch (ValidationException $exception) {
                $failures[] = $roster->studentName() . ': ' . collect($exception->errors())->flatten()->first();
            }
        }

        $notification = Notification::make();

        if ($failures === []) {
            $notification->success()->title("{$done} pemain diperbarui");
        } else {
            $notification->warning()->title("{$done} pemain diperbarui, " . count($failures) . ' gagal')->body(NotificationBody::fromText(implode("\n", $failures)))->persistent();
        }

        $notification->send();
    }

    private static function lineupOf(CompetitionRoster $roster): ?MatchLineup
    {
        return $roster->matchLineups->first();
    }

    /** @return array<Select|TextInput> */
    private function lineupSchema(): array
    {
        return [
            Select::make('competition_roster_id')
                ->label('Pemain terverifikasi')
                ->searchable()
                ->required()
                ->getSearchResultsUsing(fn (string $search): array => $this->rosterOptions($search))
                ->getOptionLabelUsing(fn (?string $value): ?string => $value ? $this->rosterLabel($value) : null),
            Select::make('role')->label('Peran')->options(MatchLineupRole::class)->required(),
            Select::make('is_captain')->label('Kapten')->options([true => 'Ya', false => 'Tidak'])->default(false)->required(),
            TextInput::make('sort_order')->label('Urutan')->numeric()->integer()->minValue(0)->default(0)->required(),
        ];
    }

    /** @return array<string, string> */
    private function rosterOptions(string $search): array
    {
        return CompetitionRoster::query()
            ->verified()
            ->whereIn('competition_entry_id', $this->participantIds())
            ->whereDoesntHave('matchLineups', fn ($query) => $query->where('competition_match_id', $this->ownerMatch()->getKey()))
            ->where(
                fn (Builder $query): Builder => $query
                    ->whereHas('student', fn (Builder $studentQuery): Builder => $studentQuery->whereLike('name', '%' . addcslashes($search, '%_\\') . '%'))
            )
            ->with(['student', 'entry.tenant', 'entry.tournamentTeam'])
            ->orderBy('competition_entry_id')->orderBy('jersey_number')->limit(50)->get()
            ->mapWithKeys(fn (CompetitionRoster $roster): array => [
                $roster->getKey() => $roster->entry->participantLabel() . ' · ' . $roster->studentName()
                    . ($roster->jersey_number ? ' (#' . $roster->jersey_number . ')' : ''),
            ])->all();
    }

    private function rosterLabel(string $rosterId): ?string
    {
        $roster = CompetitionRoster::query()->verified()->whereIn('competition_entry_id', $this->participantIds())
            ->whereKey($rosterId)->with(['student', 'entry.tenant', 'entry.tournamentTeam'])->first();

        return $roster ? $roster->entry->participantLabel() . ' · ' . $roster->studentName()
            . ($roster->jersey_number ? ' (#' . $roster->jersey_number . ')' : '') : null;
    }

    /** @return list<string> */
    private function participantIds(): array
    {
        return array_values(array_filter([
            $this->ownerMatch()->home_entry_id,
            $this->ownerMatch()->away_entry_id,
        ]));
    }

    private function canAccessLineups(): bool
    {
        return auth('lts')->user()?->hasPermission('match-events.manage') === true;
    }

    private function lineupLockedReason(): ?string
    {
        $status = $this->ownerMatch()->status;

        if ($status === CompetitionMatchStatus::Scheduled) {
            return null;
        }

        return $status === CompetitionMatchStatus::Draft
            ? 'Susunan hanya bisa diisi saat pertandingan Terjadwal. Atur jadwal pertandingan terlebih dahulu (status saat ini: Draf).'
            : "Susunan terkunci karena pertandingan berstatus {$status->getLabel()}. Susunan hanya bisa diubah saat Terjadwal.";
    }

    private function canManageLineups(): bool
    {
        return $this->ownerMatch()->status === CompetitionMatchStatus::Scheduled
            && auth('lts')->user()?->hasPermission('match-events.manage') === true;
    }

    private function ownerMatch(): CompetitionMatch
    {
        $owner = $this->getOwnerRecord();
        abort_unless($owner instanceof CompetitionMatch, 404);

        return $owner;
    }

    private function ltsActor(): LtsUser
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser, 403);

        return $actor;
    }

    private static function isCaptain(mixed $value): bool
    {
        return in_array($value, [true, 1, '1'], true);
    }
}
