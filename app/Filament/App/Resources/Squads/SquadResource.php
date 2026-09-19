<?php

namespace App\Filament\App\Resources\Squads;

use App\Filament\App\Resources\TenantResource;
use App\Models\Squad;
use App\Models\User;
use App\Services\NameCodeGenerator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use UnitEnum;

class SquadResource extends TenantResource
{
    protected static ?string $model = Squad::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Siswa';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Data Tim';

    protected static ?string $modelLabel = 'Data Tim';

    protected static ?string $pluralModelLabel = 'Data Tim';

    protected static string $viewPermission = 'squad.view';

    protected static ?string $createPermission = 'squad.create';

    protected static ?string $updatePermission = 'squad.update';

    protected static ?string $deletePermission = 'squad.delete';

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
                            fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                        )
                        ->searchable()
                        ->preload()
                        ->required(),
                    Grid::make(1)->schema([
                        TextInput::make('name')
                            ->label('Nama Tim')
                            ->placeholder('Contoh: Tim Utama')
                            ->required()
                            ->maxLength(100)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, ?string $state): mixed => $set('code', static::generateCode($state))),
                        TextInput::make('code')
                            ->label('Kode Tim')
                            ->placeholder('Contoh: tim_utama_123456')
                            ->helperText('Kode otomatis dari nama dengan suffix angka acak 6 digit dan tidak dapat diubah manual.')
                            ->readOnly()
                            ->required()
                            ->alphaDash()
                            ->maxLength(50)
                            ->scopedUnique(
                                Squad::class,
                                'code',
                                ignoreRecord: true,
                                modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                            )
                            ->validationMessages(['unique' => 'Kode tim sudah digunakan.']),
                    ]),
                    Toggle::make('is_active')
                        ->label('Status aktif')
                        ->default(true),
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
            TextColumn::make('name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('code')->label('Kode')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('ageClass.name')->label('Kelompok Usia')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge(),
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
        ])->recordActions([
            EditAction::make()
                ->icon(Heroicon::OutlinedPencil)
                ->iconButton()
                ->tooltip('Ubah Tim')
                ->visible(fn (Model $record): bool => static::canEdit($record)),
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
            RelationManagers\CoachAssignmentsRelationManager::class,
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
                ->where('coach_profile_id', $coachProfileId));
        }

        return $query;
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }
}
