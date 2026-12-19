<?php

namespace App\Filament\App\Resources\TournamentTeams\RelationManagers;

use App\Enums\FootballPosition;
use App\Filament\App\Resources\TournamentTeams\TournamentTeamResource;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Support\StudentAge;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TournamentRostersRelationManager extends RelationManager
{
    protected static string $relationship = 'rosters';

    protected static ?string $title = 'Daftar Pemain';

    protected static ?string $modelLabel = 'Pemain';

    protected static ?string $pluralModelLabel = 'Pemain';

    protected static bool $isLazy = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof TournamentTeam
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('tournament.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.name')
                    ->label('Pemain')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('student.birth_date')
                    ->label('Tanggal lahir')
                    ->date('d M Y')
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('jersey_number')
                    ->label('No. punggung')
                    ->placeholder('Belum diisi')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $this->orderByJerseyNumber($query, $direction)),
                TextColumn::make('position')
                    ->label('Posisi')
                    ->formatStateUsing(fn (?string $state): ?string => FootballPosition::labelFor($state) ?? $state)
                    ->placeholder('-')
                    ->wrap()
                    ->sortable()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $matchedValues = FootballPosition::matchingValues($search);

                        return $query->where(function (Builder $positionQuery) use ($search, $matchedValues): void {
                            $positionQuery->whereRaw('LOWER(position) LIKE LOWER(?)', ["%{$search}%"]);

                            if ($matchedValues !== []) {
                                $positionQuery->orWhereIn('position', $matchedValues);
                            }
                        });
                    }),
                TextColumn::make('eligibility')
                    ->label('Status')
                    ->badge()
                    ->state(fn (TournamentRoster $record): string => $this->issueFor($record) === null ? 'Siap' : 'Perlu diperbaiki')
                    ->color(fn (string $state): string => $state === 'Siap' ? 'success' : 'danger')
                    ->tooltip(fn (TournamentRoster $record): ?string => $this->issueFor($record)),
                TextColumn::make('notes')
                    ->label('Catatan')
                    ->placeholder('-')
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('assigned_at')
                    ->label('Ditambahkan')
                    ->dateTime()
                    ->timezone(fn (): string => TenantTimezone::forUser(auth()->user()))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('student:id,name,birth_date'))
            ->defaultSort(fn (Builder $query): Builder => $this->orderByJerseyNumber($query, 'asc')->orderBy('id'))
            ->description(fn (): ?string => $this->eligibilityHint())
            ->filters([
                SelectFilter::make('position')
                    ->label('Posisi')
                    ->options(FootballPosition::groupedOptions()),
                TernaryFilter::make('jersey_filled')
                    ->label('Nomor punggung')
                    ->placeholder('Semua pemain')
                    ->trueLabel('Sudah diisi')
                    ->falseLabel('Belum diisi')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('jersey_number'),
                        false: fn (Builder $query): Builder => $query->whereNull('jersey_number'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->emptyStateHeading('Belum ada pemain di tim ini')
            ->emptyStateDescription(fn (): string => 'Klik "Tambah Pemain" atau "Tambah Banyak Pemain". ' . ($this->eligibilityHint() ?? 'Pilih kelompok usia tim terlebih dahulu.'))
            ->emptyStateIcon(Heroicon::OutlinedUsers)
            ->headerActions([
                Action::make('addRoster')
                    ->label('Tambah Pemain')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->modalHeading('Tambah Pemain ke Tim')
                    ->modalDescription(fn (): ?string => $this->eligibilityHint())
                    ->modalSubmitActionLabel('Simpan')
                    ->modalCancelActionLabel('Batal')
                    ->schema($this->formComponents())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (array $data): void {
                        $user = auth()->user();
                        $team = $this->getOwnerRecord();
                        abort_unless($user instanceof User && static::canManage() && $team instanceof TournamentTeam, 403);
                        abort_unless((string) $team->tenant_id === (string) $user->tenant_id, 404);

                        $student = $this->eligibleStudentsQuery($team, $user)
                            ->whereKey($data['student_id'] ?? null)
                            ->first();

                        if (! $student instanceof Student) {
                            $this->notifyAndThrowValidationException(
                                ValidationException::withMessages([
                                    'student_id' => 'Siswa tidak valid atau sudah ada di tim ini.',
                                ]),
                                'Gagal menambahkan pemain',
                            );
                        }

                        $jerseyNumber = $this->normalizeJerseyNumber($data['jersey_number'] ?? null);
                        $this->ensureUniqueJerseyNumber($team, $jerseyNumber);

                        TournamentRoster::query()->create([
                            'tenant_id' => $user->tenant_id,
                            'tournament_team_id' => $team->id,
                            'student_id' => $student->id,
                            'jersey_number' => $jerseyNumber,
                            'position' => $this->normalizeOptionalString($data['position'] ?? null),
                            'assigned_by' => $user->id,
                            'assigned_at' => now(),
                            'notes' => $this->normalizeOptionalString($data['notes'] ?? null),
                        ]);

                        Notification::make()->success()->title('Pemain ditambahkan ke tim')->send();
                        $this->refreshRelationTable(resetPage: true);
                    }),
                Action::make('addMultipleRoster')
                    ->label('Tambah Banyak Pemain')
                    ->icon(Heroicon::OutlinedUsers)
                    ->color('gray')
                    ->modalHeading('Tambah Banyak Pemain ke Tim')
                    ->modalDescription(fn (): string => 'Centang pemain yang ingin dimasukkan sekaligus. ' . ($this->eligibilityHint() ?? ''))
                    ->modalSubmitActionLabel('Tambahkan Terpilih')
                    ->modalCancelActionLabel('Batal')
                    ->schema([
                        CheckboxList::make('student_ids')
                            ->label('Pemain yang tersedia')
                            ->options(function (): array {
                                $user = auth()->user();
                                $team = $this->getOwnerRecord();

                                if (! $user instanceof User || ! $team instanceof TournamentTeam) {
                                    return [];
                                }

                                return $this->eligibleStudentOptions($team, $user);
                            })
                            ->searchable()
                            ->searchPrompt('Cari nama pemain...')
                            ->bulkToggleable()
                            ->columns(['default' => 1, 'sm' => 2])
                            ->noSearchResultsMessage('Pemain tidak ditemukan')
                            ->helperText(fn (): ?string => $this->eligibleStudentOptionsForCurrentTeam() === []
                                ? 'Belum ada pemain yang memenuhi syarat. Pastikan siswa berstatus aktif, sudah diterima, dan tahun lahirnya sesuai kelompok usia tim.'
                                : null)
                            ->required()
                            ->minItems(1)
                            ->validationMessages([
                                'required' => 'Pilih minimal satu pemain untuk ditambahkan ke tim.',
                                'min' => 'Pilih minimal satu pemain untuk ditambahkan ke tim.',
                            ]),
                        Toggle::make('auto_generate_jersey')
                            ->label('Isi nomor punggung otomatis')
                            ->helperText('Nomor 1–99 yang belum dipakai tim ini diberikan berurutan. Bisa diubah satu per satu setelahnya.')
                            ->default(true),
                    ])
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (array $data): void {
                        $user = auth()->user();
                        $team = $this->getOwnerRecord();
                        abort_unless($user instanceof User && static::canManage() && $team instanceof TournamentTeam, 403);
                        abort_unless((string) $team->tenant_id === (string) $user->tenant_id, 404);

                        $selectedIds = array_values(array_unique(array_filter(
                            is_array($data['student_ids'] ?? null) ? $data['student_ids'] : [],
                            static fn (mixed $id): bool => is_string($id) && $id !== '',
                        )));

                        if ($selectedIds === []) {
                            $this->notifyAndThrowValidationException(
                                ValidationException::withMessages([
                                    'student_ids' => 'Pilih minimal satu pemain untuk ditambahkan ke tim.',
                                ]),
                                'Gagal menambahkan pemain',
                            );
                        }

                        $students = $this->eligibleStudentsQuery($team, $user)
                            ->whereIn('id', $selectedIds)
                            ->orderBy('name')
                            ->get();

                        if ($students->isEmpty()) {
                            $this->notifyAndThrowValidationException(
                                ValidationException::withMessages([
                                    'student_ids' => 'Semua pemain yang dipilih tidak memenuhi syarat atau sudah ada di tim ini.',
                                ]),
                                'Gagal menambahkan pemain',
                            );
                        }

                        $autoJersey = (bool) ($data['auto_generate_jersey'] ?? false);
                        $usedNumbers = $autoJersey ? $this->usedJerseyNumbers($team) : [];

                        DB::transaction(function () use ($students, $user, $team, $autoJersey, &$usedNumbers): void {
                            $now = now();

                            foreach ($students as $student) {
                                $jerseyNumber = null;

                                if ($autoJersey) {
                                    foreach (range(1, 99) as $candidate) {
                                        if (! in_array($candidate, $usedNumbers, true)) {
                                            $usedNumbers[] = $candidate;
                                            $jerseyNumber = (string) $candidate;

                                            break;
                                        }
                                    }
                                }

                                TournamentRoster::query()->create([
                                    'tenant_id' => $user->tenant_id,
                                    'tournament_team_id' => $team->id,
                                    'student_id' => $student->id,
                                    'jersey_number' => $jerseyNumber,
                                    'assigned_by' => $user->id,
                                    'assigned_at' => $now,
                                ]);
                            }
                        });

                        Notification::make()
                            ->success()
                            ->title("{$students->count()} pemain ditambahkan ke tim")
                            ->send();

                        $this->refreshRelationTable(resetPage: true);
                    }),
            ])
            ->recordActions([
                Action::make('editRoster')
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Ubah nomor punggung, posisi, dan catatan')
                    ->modalHeading(fn (TournamentRoster $record): string => 'Ubah Data Pemain · ' . ($record->student?->name ?? 'Pemain'))
                    ->modalSubmitActionLabel('Simpan')
                    ->modalCancelActionLabel('Batal')
                    ->schema(fn (TournamentRoster $record): array => $this->formComponents($record))
                    ->fillForm(fn (TournamentRoster $record): array => [
                        'jersey_number' => $record->jersey_number,
                        'position' => $record->position,
                        'notes' => $record->notes,
                    ])
                    ->visible(fn (TournamentRoster $record): bool => static::canManage() && (string) $record->tenant_id === (string) auth()->user()?->tenant_id)
                    ->action(function (TournamentRoster $record, array $data): void {
                        $user = auth()->user();
                        $team = $this->getOwnerRecord();
                        abort_unless($user instanceof User && static::canManage() && $team instanceof TournamentTeam, 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id && (string) $record->tournament_team_id === (string) $team->id, 404);

                        $jerseyNumber = $this->normalizeJerseyNumber($data['jersey_number'] ?? null);
                        $this->ensureUniqueJerseyNumber($team, $jerseyNumber, $record);

                        $record->update([
                            'jersey_number' => $jerseyNumber,
                            'position' => $this->normalizeOptionalString($data['position'] ?? null),
                            'notes' => $this->normalizeOptionalString($data['notes'] ?? null),
                        ]);

                        Notification::make()->success()->title('Data pemain diperbarui')->send();
                        $this->refreshRelationTable();
                    }),
                Action::make('removeRoster')
                    ->label('Keluarkan dari tim')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedUserMinus)
                    ->iconButton()
                    ->tooltip('Keluarkan dari tim')
                    ->requiresConfirmation()
                    ->modalHeading(fn (TournamentRoster $record): string => 'Keluarkan ' . ($record->student?->name ?? 'pemain') . ' dari tim?')
                    ->modalDescription('Data siswa tidak dihapus. Pemain hanya dikeluarkan dari daftar pemain tim ini.')
                    ->modalSubmitActionLabel('Ya, keluarkan')
                    ->visible(fn (TournamentRoster $record): bool => static::canManage() && (string) $record->tenant_id === (string) auth()->user()?->tenant_id)
                    ->action(function (TournamentRoster $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canManage(), 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404);
                        $record->delete();
                        Notification::make()->success()->title('Pemain dikeluarkan dari tim')->send();
                        $this->refreshRelationTable();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('removeSelectedRosters')
                        ->label('Keluarkan terpilih dari tim')
                        ->icon(Heroicon::OutlinedUserMinus)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Keluarkan pemain terpilih dari tim?')
                        ->modalDescription('Data siswa tidak dihapus. Pemain hanya dikeluarkan dari daftar pemain tim ini.')
                        ->modalSubmitActionLabel('Ya, keluarkan')
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::canManage())
                        ->action(function (Collection $records): void {
                            $user = auth()->user();
                            $team = $this->getOwnerRecord();
                            abort_unless($user instanceof User && static::canManage() && $team instanceof TournamentTeam, 403);

                            $removed = $records
                                ->filter(fn (TournamentRoster $record): bool => (string) $record->tenant_id === (string) $user->tenant_id
                                    && (string) $record->tournament_team_id === (string) $team->id)
                                ->each(fn (TournamentRoster $record): ?bool => $record->delete())
                                ->count();

                            Notification::make()->success()->title("{$removed} pemain dikeluarkan dari tim")->send();
                            $this->refreshRelationTable();
                        }),
                ]),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(?TournamentRoster $editingRecord = null): array
    {
        $components = [];

        if (! $editingRecord instanceof TournamentRoster) {
            $components[] = Select::make('student_id')
                ->label('Pemain')
                ->options(function (): array {
                    $user = auth()->user();
                    $team = $this->getOwnerRecord();

                    if (! $user instanceof User || ! $team instanceof TournamentTeam) {
                        return [];
                    }

                    return $this->eligibleStudentOptions($team, $user);
                })
                ->placeholder('Pilih pemain')
                ->searchable()
                ->preload()
                ->noOptionsMessage('Belum ada siswa yang memenuhi syarat untuk ditambahkan')
                ->required()
                ->validationMessages([
                    'required' => 'Pemain wajib dipilih.',
                ]);
        }

        $components[] = TextInput::make('jersey_number')
            ->label('Nomor punggung (opsional)')
            ->numeric()
            ->step(1)
            ->minValue(1)
            ->maxValue(99)
            ->regex('/^\d+$/')
            ->nullable()
            ->validationMessages([
                'numeric' => 'Nomor punggung harus berupa angka.',
                'regex' => 'Nomor punggung harus berupa angka bulat tanpa koma atau tanda minus.',
                'min' => 'Nomor punggung minimal 1.',
                'max' => 'Nomor punggung maksimal 99.',
            ])
            ->helperText('Angka 1–99 dan tidak boleh sama dengan pemain lain di tim ini. Boleh dikosongkan; klik ikon kilau untuk mengisi nomor yang masih kosong.')
            ->suffixAction(
                Action::make('generateJerseyNumber')
                    ->label('Generate')
                    ->icon(Heroicon::OutlinedSparkles)
                    ->tooltip('Generate nomor punggung yang belum dipakai')
                    ->action(function (Set $set) use ($editingRecord): void {
                        $user = auth()->user();
                        $team = $this->getOwnerRecord();
                        abort_unless($user instanceof User && static::canManage() && $team instanceof TournamentTeam, 403);
                        abort_unless((string) $team->tenant_id === (string) $user->tenant_id, 404);

                        $jerseyNumber = $this->nextAvailableJerseyNumber($team, $editingRecord);

                        if ($jerseyNumber === null) {
                            Notification::make()->warning()->title('Semua nomor punggung 1–99 sudah dipakai tim ini')->send();

                            return;
                        }

                        $set('jersey_number', (string) $jerseyNumber);
                    }),
            );
        $components[] = Select::make('position')
            ->label('Posisi bermain (opsional)')
            ->options(FootballPosition::groupedOptions())
            ->placeholder('Pilih posisi bermain')
            ->searchable()
            ->searchPrompt('Cari posisi (contoh: GK, Kiper, Bek Tengah, ST)...')
            ->noSearchResultsMessage('Posisi tidak ditemukan')
            ->optionsLimit(100)
            ->native(false)
            ->nullable()
            ->in(FootballPosition::values())
            ->helperText('Pilih posisi standar sepak bola agar data konsisten.')
            ->validationMessages([
                'in' => 'Pilih posisi bermain yang valid dari daftar.',
            ]);
        $components[] = Textarea::make('notes')
            ->label('Catatan (opsional)')
            ->trim()
            ->nullable()
            ->maxLength(1000)
            ->rows(3)
            ->validationMessages([
                'max' => 'Catatan maksimal 1000 karakter.',
            ]);

        return $components;
    }

    private function eligibleStudentsQuery(TournamentTeam $team, User $user): Builder
    {
        $today = TenantTimezone::todayForUser($user);

        $query = Student::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('registration_status', 'accepted')
            ->where('player_status', 'active')
            ->whereNotIn('id', $team->rosters()->select('student_id'));

        $ageClass = $team->resolvedAgeClass();

        if ($ageClass !== null) {
            $birthDateRange = StudentAge::birthDateRangeForAge($ageClass->age, $today);

            return $query->whereBetween('birth_date', [$birthDateRange['from'], $birthDateRange['to']]);
        }

        if ($team->squad_id !== null) {
            $todayDate = $today->toDateString();

            return $query->whereHas('squadMemberships', fn (Builder $membershipQuery): Builder => $membershipQuery
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                ->where('squad_id', $team->squad_id)
                ->where(fn (Builder $endsQuery): Builder => $endsQuery->whereNull('ends_at')->orWhereDate('ends_at', '>=', $todayDate)));
        }

        return $query->whereRaw('1 = 0');
    }

    /** @return array<string, string> */
    private function eligibleStudentOptions(TournamentTeam $team, User $user): array
    {
        return $this->eligibleStudentsQuery($team, $user)
            ->orderBy('name')
            ->get(['id', 'name', 'birth_date'])
            ->mapWithKeys(static fn (Student $student): array => [
                $student->getKey() => $student->birth_date !== null
                    ? "{$student->name} ({$student->birth_date->format('d M Y')})"
                    : $student->name,
            ])
            ->all();
    }

    private function ensureUniqueJerseyNumber(TournamentTeam $team, ?string $jerseyNumber, ?TournamentRoster $ignoring = null): void
    {
        if ($jerseyNumber === null) {
            return;
        }

        $exists = $team->rosters()
            ->where('jersey_number', $jerseyNumber)
            ->when($ignoring instanceof TournamentRoster, fn (Builder $query): Builder => $query->whereKeyNot($ignoring->getKey()))
            ->exists();

        if ($exists) {
            $this->notifyAndThrowValidationException(
                ValidationException::withMessages([
                    'jersey_number' => "Nomor punggung {$jerseyNumber} sudah digunakan pemain lain di tim ini.",
                ]),
                'Nomor punggung sudah digunakan',
            );
        }
    }

    /** @return list<int> */
    private function usedJerseyNumbers(TournamentTeam $team, ?TournamentRoster $ignoring = null): array
    {
        return $team->rosters()
            ->whereNotNull('jersey_number')
            ->when($ignoring instanceof TournamentRoster, fn (Builder $query): Builder => $query->whereKeyNot($ignoring->getKey()))
            ->pluck('jersey_number')
            ->map(fn (string | int $number): int => (int) $number)
            ->filter(fn (int $number): bool => $number >= 1 && $number <= 99)
            ->all();
    }

    private function nextAvailableJerseyNumber(TournamentTeam $team, ?TournamentRoster $ignoring = null): ?int
    {
        $usedNumbers = $this->usedJerseyNumbers($team, $ignoring);

        foreach (range(1, 99) as $number) {
            if (! in_array($number, $usedNumbers, true)) {
                return $number;
            }
        }

        return null;
    }

    /** A jersey number is stored as a plain 1-99 integer string so "07" and "7" are the same number. */
    private function normalizeJerseyNumber(mixed $value): ?string
    {
        $jerseyNumber = $this->normalizeOptionalString(is_int($value) || is_float($value) ? (string) (int) $value : $value);

        return $jerseyNumber !== null && ctype_digit($jerseyNumber) ? (string) (int) $jerseyNumber : $jerseyNumber;
    }

    private function orderByJerseyNumber(Builder $query, string $direction): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return $query
            ->orderByRaw('jersey_number IS NULL')
            ->orderByRaw("LENGTH(jersey_number) {$direction}")
            ->orderBy('jersey_number', $direction);
    }

    private function issueFor(TournamentRoster $roster): ?string
    {
        $team = $this->getOwnerRecord();

        return $team instanceof TournamentTeam
            ? (TournamentTeamResource::readiness($team)['issues'][(string) $roster->getKey()] ?? null)
            : null;
    }

    private function eligibilityHint(): ?string
    {
        $team = $this->getOwnerRecord();
        $ageClass = $team instanceof TournamentTeam ? $team->resolvedAgeClass() : null;
        $birthYear = TournamentTeamResource::eligibleBirthYear($ageClass);

        return $birthYear === null
            ? null
            : "Yang bisa ditambahkan: siswa aktif yang sudah diterima dan lahir tahun {$birthYear} ({$ageClass->name}).";
    }

    /** @return array<string, string> */
    private function eligibleStudentOptionsForCurrentTeam(): array
    {
        $user = auth()->user();
        $team = $this->getOwnerRecord();

        return $user instanceof User && $team instanceof TournamentTeam
            ? $this->eligibleStudentOptions($team, $user)
            : [];
    }

    private function normalizeOptionalString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function notifyAndThrowValidationException(ValidationException $exception, string $title): never
    {
        $errors = $exception->errors();
        $firstMessage = collect($errors)->flatten()->first();
        $prefixed = [];

        foreach ($errors as $key => $messages) {
            $targetKey = str_starts_with($key, 'mountedActions.') ? $key : "mountedActions.0.data.{$key}";
            $prefixed[$targetKey] = $messages;
        }

        Notification::make()
            ->danger()
            ->title($title)
            ->body(is_string($firstMessage) && $firstMessage !== '' ? $firstMessage : 'Periksa kembali data yang diisikan.')
            ->send();

        throw ValidationException::withMessages($prefixed);
    }

    private function refreshRelationTable(bool $resetPage = false): void
    {
        if ($resetPage) {
            $this->resetPage();
        }

        $team = $this->getOwnerRecord();

        if ($team instanceof TournamentTeam) {
            TournamentTeamResource::forgetReadiness($team);
        }

        $this->flushCachedTableRecords();
        $this->forceRender();
        $this->dispatch('tournament-roster-changed');
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('tournament.roster.manage'));
    }
}
