<?php

namespace App\Filament\App\Resources\Squads\RelationManagers;

use App\Exceptions\ApiException;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Services\SquadMembershipService;
use App\Support\StudentAge;
use App\Support\StudentValueLabel;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StudentMembershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    protected static ?string $title = 'Siswa Aktif';

    protected static bool $showHistory = false;

    protected static bool $isLazy = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof Squad
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('squad.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formSchema());
    }

    public function table(Table $table): Table
    {
        $squadId = (string) $this->getOwnerRecord()->getKey();

        return $table
            ->columns([
                TextColumn::make('student.name')->label('Siswa')->searchable(),
                TextColumn::make('starts_at')->label('Mulai')->date()->sortable(),
                TextColumn::make('ends_at')->label('Selesai')->date()->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::status($state))
                    ->badge()
                    ->color(fn (?string $state): string => StudentValueLabel::statusColor($state)),
                TextColumn::make('source')->label('Sumber')->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::source($state))->badge(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('student:id,name,birth_date')
                ->where('status', static::$showHistory ? StudentSquadMembership::STATUS_ENDED : StudentSquadMembership::STATUS_ACTIVE)
                ->orderByDesc('starts_at')
                ->orderByDesc('id'))
            ->headerActions([
                Action::make('assignStudent')
                    ->label('Tambah Siswa')
                    ->schema($this->formSchema())
                    ->visible(fn (): bool => ! static::$showHistory && static::canAssign())
                    ->action(function (array $data) use ($squadId): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        $squad = Squad::query()
                            ->where('tenant_id', $user->tenant_id)
                            ->whereKey($squadId)
                            ->firstOrFail();

                        try {
                            $count = app(SquadMembershipService::class)->assignMany($user, $squad, $data['student_ids'], $data);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal menambahkan siswa')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title("{$count} siswa berhasil ditambahkan ke tim")
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('endMembership')
                    ->label('Akhiri')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Akhiri keanggotaan')
                    ->schema([
                        DatePicker::make('ends_at')
                            ->label('Tanggal selesai')
                            ->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())
                            ->minDate(fn (StudentSquadMembership $record): ?string => $record->starts_at?->toDateString())
                            ->required()
                            ->validationMessages([
                                'required' => 'Tanggal selesai wajib diisi.',
                                'after_or_equal' => 'Tanggal selesai tidak boleh mendahului tanggal mulai.',
                            ]),
                    ])
                    ->visible(fn (StudentSquadMembership $record): bool => static::canEnd() && $record->status === StudentSquadMembership::STATUS_ACTIVE)
                    ->action(function (StudentSquadMembership $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        try {
                            app(SquadMembershipService::class)->update($user, (string) $record->id, [
                                'ends_at' => $data['ends_at'],
                                'status' => StudentSquadMembership::STATUS_ENDED,
                            ]);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal mengakhiri keanggotaan')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Keanggotaan siswa berhasil diakhiri')
                            ->send();
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formSchema(): array
    {
        $squad = $this->getOwnerRecord();

        return [
            CheckboxList::make('student_ids')
                ->label('Siswa')
                ->options(fn (): array => $squad instanceof Squad ? static::eligibleStudentOptions($squad) : [])
                ->searchable()
                ->helperText(fn (): ?string => $squad instanceof Squad && static::eligibleStudentOptions($squad) === []
                    ? 'Semua siswa sudah memiliki tim.'
                    : null)
                ->bulkToggleable()
                ->columns(2)
                ->required()
                ->validationMessages([
                    'required' => 'Pilih minimal satu siswa.',
                ]),
            DatePicker::make('starts_at')
                ->label('Mulai')
                ->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())
                ->required()
                ->validationMessages([
                    'required' => 'Tanggal mulai wajib diisi.',
                ]),
            Textarea::make('notes')
                ->label('Catatan')
                ->maxLength(500)
                ->rows(3)
                ->validationMessages([
                    'max' => 'Catatan maksimal 500 karakter.',
                ]),
        ];
    }

    private static function canAssign(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('squad.student.assign'));
    }

    private static function canEnd(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('squad.student.end_membership'));
    }

    /** @return array<string, string> */
    private static function eligibleStudentOptions(Squad $squad): array
    {
        $user = auth()->user();
        $age = $squad->ageClass?->age;

        if (! $user instanceof User || $age === null || (string) $squad->tenant_id !== (string) $user->tenant_id) {
            return [];
        }

        $birthDateRange = StudentAge::birthDateRangeForAge($age, TenantTimezone::todayForUser($user));

        return Student::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereBetween('birth_date', [$birthDateRange['from'], $birthDateRange['to']])
            ->whereDoesntHave('squadMemberships', fn (Builder $query): Builder => $query->where('status', StudentSquadMembership::STATUS_ACTIVE))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
