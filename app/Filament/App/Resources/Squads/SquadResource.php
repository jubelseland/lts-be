<?php

namespace App\Filament\App\Resources\Squads;

use App\Filament\App\Resources\TenantResource;
use App\Models\AgeClass;
use App\Models\CoachSquadAssignment;
use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Services\NameCodeGenerator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use UnitEnum;

class SquadResource extends TenantResource
{
    protected static ?string $model = Squad::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Siswa';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Data Tim';

    protected static ?string $modelLabel = 'Data Tim';

    protected static ?string $pluralModelLabel = 'Data Tim';

    protected static string $viewPermission = 'squad.view';

    protected static ?string $createPermission = 'squad.create';

    protected static ?string $updatePermission = 'squad.update';

    protected static ?string $deletePermission = 'squad.delete';

    public static function getBreadcrumb(): string
    {
        return 'Data Tim';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Tim')
                ->columnSpanFull()
                ->schema([
                    Select::make('age_class_id')
                        ->label('Kelompok Usia')
                        ->relationship(
                            'ageClass',
                            'name',
                            fn (Builder $query, ?Squad $record): Builder => $query
                                ->where('tenant_id', auth()->user()?->tenant_id)
                                ->where(function (Builder $ageQuery) use ($record): void {
                                    $ageQuery->where('is_active', true);

                                    if ($record?->age_class_id !== null) {
                                        $ageQuery->orWhereKey($record->age_class_id);
                                    }
                                })
                                ->orderBy('age')
                                ->orderBy('name'),
                        )
                        ->getOptionLabelFromRecordUsing(fn (AgeClass $ageClass): string => $ageClass->name
                            . ($ageClass->age !== null ? " (U-{$ageClass->age})" : '')
                            . ($ageClass->is_active ? '' : ' [Nonaktif]'))
                        ->searchable()
                        ->preload()
                        ->required()
                        ->disabled(fn (?Squad $record): bool => $record instanceof Squad
                            && ($record->memberships()->where('status', StudentSquadMembership::STATUS_ACTIVE)->exists()
                                || $record->progressionRulesFrom()->exists()
                                || $record->progressionRulesTo()->exists()))
                        ->dehydrated()
                        ->helperText(fn (?Squad $record): ?string => $record instanceof Squad
                            && ($record->memberships()->where('status', StudentSquadMembership::STATUS_ACTIVE)->exists()
                                || $record->progressionRulesFrom()->exists()
                                || $record->progressionRulesTo()->exists())
                            ? 'Kelompok usia tidak dapat diubah selama tim masih memiliki siswa aktif atau jalur kenaikan.'
                            : null)
                        ->validationMessages([
                            'required' => 'Kelompok usia wajib dipilih.',
                        ]),
                    Grid::make(1)->schema([
                        TextInput::make('name')
                            ->label('Nama Tim')
                            ->placeholder('Contoh: Tim Utama')
                            ->trim()
                            ->required()
                            ->maxLength(100)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $state, ?Squad $record): void {
                                if ($record === null && blank($get('code')) && filled($state)) {
                                    $set('code', static::generateCode($state));
                                }
                            })
                            ->validationMessages([
                                'required' => 'Nama tim wajib diisi.',
                                'max' => 'Nama tim maksimal 100 karakter.',
                            ]),
                        TextInput::make('code')
                            ->label('Kode Tim')
                            ->placeholder('Otomatis dibuat setelah nama tim diisi, atau isi manual')
                            ->helperText('Kode otomatis dari nama, 2 digit kode Akademi, dan 4 digit acak. Kode tersimpan tidak berubah.')
                            ->trim()
                            ->nullable()
                            ->required(fn (?Squad $record): bool => $record !== null)
                            ->readOnly(fn (?Squad $record): bool => $record !== null)
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? trim($state) : null)
                            ->alphaDash()
                            ->maxLength(50)
                            ->scopedUnique(
                                Squad::class,
                                'code',
                                ignoreRecord: true,
                                modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                            )
                            ->validationMessages([
                                'required' => 'Kode tim wajib diisi.',
                                'alpha_dash' => 'Kode tim hanya boleh berisi huruf, angka, tanda hubung (-), dan garis bawah (_).',
                                'max' => 'Kode tim maksimal 50 karakter.',
                                'unique' => 'Kode tim sudah digunakan.',
                            ]),
                    ]),
                    Toggle::make('is_active')
                        ->label('Status aktif')
                        ->default(true),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Tim')
                ->columns(3)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('code')
                        ->label('Kode Tim')
                        ->copyable()
                        ->placeholder('-'),
                    TextEntry::make('name')
                        ->label('Nama Tim'),
                    TextEntry::make('ageClass.name')
                        ->label('Kelompok Usia')
                        ->state(fn (Squad $record): string => $record->ageClass !== null
                            ? $record->ageClass->name . ' (' . static::ageClassLabel($record->ageClass) . ')'
                            : 'Usia belum diatur')
                        ->badge()
                        ->color('info'),
                    TextEntry::make('is_active')
                        ->label('Status')
                        ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                        ->badge()
                        ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                    TextEntry::make('active_students_summary')
                        ->label('Siswa Aktif')
                        ->state(fn (Squad $record): int => $record->memberships()
                            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                            ->count())
                        ->badge(),
                    TextEntry::make('active_coach_summary')
                        ->label('Pelatih Aktif')
                        ->state(function (Squad $record): string {
                            $assignment = $record->coachAssignments()
                                ->where('is_active', true)
                                ->with('coachProfile.employee:id,full_name')
                                ->first();

                            return $assignment instanceof CoachSquadAssignment
                                ? ($assignment->coachProfile?->employee?->full_name ?? '-')
                                : 'Belum ada pelatih';
                        }),
                    TextEntry::make('transfer_destination_summary')
                        ->label('Tim Tujuan Kenaikan')
                        ->state(function (Squad $record): string {
                            $record->loadMissing([
                                'progressionRulesFrom' => fn (HasMany $query): HasMany => $query
                                    ->where('is_active', true)
                                    ->with('toSquad.ageClass'),
                            ]);

                            return static::transferDestinationLabel($record);
                        })
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function codeFromName(?string $name): string
    {
        return Str::slug($name ?? '', '_');
    }

    public static function generateCode(?string $name): string
    {
        return app(NameCodeGenerator::class)->generate(
            Squad::class,
            $name,
            auth()->user()?->tenant_id,
            'code',
            50,
        );
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('code')
                ->label('Kode Tim')
                ->searchable()
                ->sortable()
                ->copyable()
                ->copyMessage('Kode tim disalin')
                ->tooltip('Klik untuk menyalin kode tim')
                ->width('12rem')
                ->wrap()
                ->grow(false),
            TextColumn::make('name')
                ->label('Nama Tim')
                ->searchable()
                ->sortable()
                ->width('20rem')
                ->wrap()
                ->formatStateUsing(fn (?string $state, Squad $record): string => static::teamNameLabel($record)),
            TextColumn::make('age_class_label')
                ->label('Kelompok usia')
                ->state(fn (Squad $record): string => static::ageClassLabel($record->ageClass))
                ->badge()
                ->color('info')
                ->width('9rem')
                ->alignCenter()
                ->grow(false),
            TextColumn::make('transfer_arrow')
                ->label('')
                ->state(fn (): string => '->')
                ->width('3rem')
                ->alignCenter()
                ->grow(false),
            TextColumn::make('transfer_to')
                ->label('Tim Transfer')
                ->state(fn (Squad $record): string => static::transferDestinationLabel($record))
                ->width('20rem')
                ->wrap(),
            TextColumn::make('active_members_count')
                ->label('Siswa Aktif')
                ->badge()
                ->sortable()
                ->width('7rem')
                ->alignCenter()
                ->grow(false),
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge()
                ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                ->width('6rem')
                ->alignCenter()
                ->grow(false),
            TextColumn::make('deletion_status')
                ->label('Keterangan')
                ->state(fn (Squad $record): ?string => $record->hasRelatedRecords()
                    ? ($record->hasScheduleRecords() ? 'Ada data jadwal' : 'Ada data terkait')
                    : null)
                ->badge()
                ->toggleable(isToggledHiddenByDefault: true)
                ->color('warning')
                ->tooltip(fn (Squad $record): ?string => $record->hasRelatedRecords()
                    ? $record->deletionRestrictionMessage()
                    : null),
        ])
            ->groups([Group::make('ageClass.age')->label('Usia')])
            ->defaultGroup('ageClass.age')
            ->groupingSettingsHidden()
            ->filters([
                SelectFilter::make('age_class_id')
                    ->label('Kelompok usia')
                    ->options(fn (): array => AgeClass::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->orderBy('age')
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => static::applyAgeClassFilter($query, $data['value'] ?? null)),
                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options(['1' => 'Aktif', '0' => 'Nonaktif'])
                    ->query(fn (Builder $query, array $data): Builder => static::applyActiveFilter($query, $data['value'] ?? null)),
                SelectFilter::make('student_membership')
                    ->label('Siswa aktif')
                    ->options([
                        'with_active_students' => 'Ada siswa aktif',
                        'without_active_students' => 'Belum ada siswa aktif',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => static::applyStudentMembershipFilter($query, $data['value'] ?? null)),
            ])->recordActions([
                Action::make('viewTeam')
                    ->label('Lihat detail')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat detail tim')
                    ->url(fn (Squad $record): string => static::getUrl('management-view', ['record' => $record]))
                    ->visible(fn (Squad $record): bool => static::canView($record)),
                EditAction::make()
                    ->icon(Heroicon::OutlinedPencil)
                    ->iconButton()
                    ->tooltip('Ubah Tim')
                    ->modalHeading('Ubah Data Tim')
                    ->successNotificationTitle('Data Tim berhasil diperbarui')
                    ->visible(fn (Model $record): bool => static::canEdit($record)),
                Action::make('activate')
                    ->label('Aktifkan Tim')
                    ->icon(Heroicon::OutlinedPlayCircle)
                    ->iconButton()
                    ->color('success')
                    ->tooltip('Aktifkan Tim')
                    ->visible(fn (Squad $record): bool => ! $record->is_active && static::canEdit($record))
                    ->action(function (Squad $record): void {
                        abort_unless(static::canEdit($record), 403);

                        $record->update(['is_active' => true]);

                        Notification::make()
                            ->success()
                            ->title('Tim berhasil diaktifkan')
                            ->send();
                    }),
                Action::make('deactivate')
                    ->label('Nonaktifkan Tim')
                    ->icon(Heroicon::OutlinedPauseCircle)
                    ->iconButton()
                    ->color('warning')
                    ->tooltip('Nonaktifkan Tim')
                    ->requiresConfirmation()
                    ->visible(fn (Squad $record): bool => $record->is_active && static::canEdit($record))
                    ->action(function (Squad $record): void {
                        abort_unless(static::canEdit($record), 403);

                        $record->update(['is_active' => false]);

                        Notification::make()
                            ->success()
                            ->title('Tim berhasil dinonaktifkan')
                            ->send();
                    }),
                DeleteAction::make()
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip(fn (Squad $record): string => $record->hasRelatedRecords()
                        ? $record->deletionRestrictionMessage()
                        : 'Hapus Tim')
                    ->successNotificationTitle('Data Tim berhasil dihapus')
                    ->visible(fn (Model $record): bool => static::canManageDelete($record))
                    ->disabled(fn (Model $record): bool => ! static::canDelete($record))
                    ->before(function (Squad $record, DeleteAction $action): void {
                        if (static::canDelete($record)) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Tim tidak dapat dihapus')
                            ->body($record->deletionRestrictionMessage())
                            ->send();

                        $action->halt();
                    }),
            ])->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activateSquads')
                        ->label('Aktifkan Tim terpilih')
                        ->icon(Heroicon::OutlinedPlayCircle)
                        ->action(function (Collection $records): void {
                            abort_unless(static::allows('squad.update'), 403);

                            $ids = $records->pluck('id')->filter()->values()->all();
                            Squad::query()
                                ->where('tenant_id', auth()->user()?->tenant_id)
                                ->whereKey($ids)
                                ->update(['is_active' => true]);

                            Notification::make()
                                ->success()
                                ->title(count($ids) . ' Tim berhasil diaktifkan')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::allows('squad.update')),
                    BulkAction::make('deactivateSquads')
                        ->label('Nonaktifkan Tim terpilih')
                        ->icon(Heroicon::OutlinedPauseCircle)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            abort_unless(static::allows('squad.update'), 403);

                            $ids = $records->pluck('id')->filter()->values()->all();
                            Squad::query()
                                ->where('tenant_id', auth()->user()?->tenant_id)
                                ->whereKey($ids)
                                ->update(['is_active' => false]);

                            Notification::make()
                                ->success()
                                ->title(count($ids) . ' Tim berhasil dinonaktifkan')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::allows('squad.update')),
                    BulkAction::make('deleteSquads')
                        ->label('Hapus Tim terpilih')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            abort_unless(static::canManageDeleteAny(), 403);

                            $totalRecords = $records
                                ->filter(fn (mixed $record): bool => $record instanceof Squad)
                                ->count();
                            $deletableRecords = $records->filter(
                                fn (mixed $record): bool => $record instanceof Squad && static::canManageDelete($record),
                            );
                            $blockedRecords = $deletableRecords->filter(
                                fn (Squad $record): bool => $record->hasRelatedRecords(),
                            );
                            $deletedRecords = $deletableRecords->reject(
                                fn (Squad $record): bool => $record->hasRelatedRecords(),
                            );

                            $deletedRecords->each(fn (Squad $record): mixed => $record->delete());

                            $deletedCount = $deletedRecords->count();
                            $blockedCount = $blockedRecords->count();
                            $notification = Notification::make()
                                ->title("Menghapus {$deletedCount} dari {$totalRecords} Tim")
                                ->body($blockedCount > 0 ? "{$blockedCount} Tim tidak dapat dihapus." : null);

                            if ($deletedCount > 0) {
                                $notification->success()->send();

                                return;
                            }

                            $notification->warning()->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::canManageDeleteAny()),
                ]),
            ]);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Squad
            && static::canManageDelete($record)
            && ! $record->hasRelatedRecords();
    }

    public static function canManageDelete(Model $record): bool
    {
        return $record instanceof Squad && parent::canDelete($record);
    }

    private static function canManageDeleteAny(): bool
    {
        return static::allows('squad.delete');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSquads::route('/'),
            'view' => Pages\ViewSquad::route('/{record}'),
            'management-view' => Pages\ViewManagedSquad::route('/{record}/management'),
        ];
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\StudentMembershipsRelationManager::class,
            RelationManagers\StudentMembershipHistoryRelationManager::class,
            RelationManagers\CoachAssignmentsRelationManager::class,
            RelationManagers\CoachAssignmentHistoryRelationManager::class,
            RelationManagers\ProgressionRulesRelationManager::class,
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user instanceof User && static::isCoachScoped($user)) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return $query->whereKey('__no_coach_scope__');
            }

            $query->whereHas('coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                ->active()
                ->where('coach_profile_id', $coachProfileId))
                ->withExists([
                    'coachAssignments as coach_accessible' => fn (Builder $assignmentQuery): Builder => $assignmentQuery
                        ->active()
                        ->where('coach_profile_id', $coachProfileId),
                ]);
        }

        return $query
            ->with([
                'ageClass:id,tenant_id,name,age',
                'progressionRulesFrom' => fn (HasMany $progressionQuery): HasMany => $progressionQuery
                    ->where('is_active', true)
                    ->with([
                        'toSquad:id,age_class_id,name',
                        'toSquad.ageClass:id,name,age',
                    ]),
            ])
            ->withCount([
                'memberships',
                'coachAssignments',
                'progressionRulesFrom',
                'progressionRulesTo',
                'scheduleTemplates',
                'trainingSessions',
                'tournamentTeams',
                'billingRules',
                'playerAchievements',
            ])
            ->orderByDesc('squads.created_at')
            ->orderByDesc('squads.id');
    }

    public static function transferDestinationLabel(Squad $record): string
    {
        $rule = $record->progressionRulesFrom
            ->first(fn (SquadProgressionRule $progressionRule): bool => $progressionRule->is_active);
        $targetSquad = $rule?->toSquad;

        if (! $targetSquad instanceof Squad) {
            return 'Masih belum ada';
        }

        return $targetSquad->name . ' - ' . static::ageClassLabel($targetSquad->ageClass);
    }

    public static function teamNameLabel(Squad $record): string
    {
        return $record->name . ' - ' . static::ageClassLabel($record->ageClass);
    }

    public static function ageClassLabel(?AgeClass $ageClass): string
    {
        return $ageClass?->age !== null
            ? 'U-' . $ageClass->age
            : 'Usia belum diatur';
    }

    /** @param array<string, mixed> $filters */
    public static function applyFilters(Builder $query, array $filters): Builder
    {
        return static::applyStudentMembershipFilter(
            static::applyActiveFilter(
                static::applyAgeClassFilter($query, data_get($filters, 'age_class_id.value')),
                data_get($filters, 'is_active.value'),
            ),
            data_get($filters, 'student_membership.value'),
        );
    }

    public static function applyAgeClassFilter(Builder $query, ?string $ageClassId): Builder
    {
        return $query->when(filled($ageClassId), fn (Builder $squadQuery): Builder => $squadQuery->where('age_class_id', $ageClassId));
    }

    public static function applyActiveFilter(Builder $query, ?string $active): Builder
    {
        return $query->when(filled($active), fn (Builder $squadQuery): Builder => $squadQuery->where('is_active', $active === '1'));
    }

    public static function applyStudentMembershipFilter(Builder $query, ?string $membership): Builder
    {
        $tenantId = auth()->user()?->tenant_id;

        return match ($membership) {
            'with_active_students' => $query->whereHas('memberships', fn (Builder $membershipQuery): Builder => $membershipQuery
                ->where('tenant_id', $tenantId)
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)),
            'without_active_students' => $query->whereDoesntHave('memberships', fn (Builder $membershipQuery): Builder => $membershipQuery
                ->where('tenant_id', $tenantId)
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)),
            default => $query,
        };
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null || (string) $record->getAttribute('tenant_id') !== (string) $user->tenant_id) {
            return false;
        }

        if (! static::isCoachScoped($user)) {
            return true;
        }

        if (array_key_exists('coach_accessible', $record->getAttributes())) {
            return (bool) $record->getAttribute('coach_accessible');
        }

        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }
}
