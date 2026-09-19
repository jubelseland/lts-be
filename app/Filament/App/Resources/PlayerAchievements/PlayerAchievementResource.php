<?php

namespace App\Filament\App\Resources\PlayerAchievements;

use App\Filament\App\Resources\TenantResource;
use App\Models\AchievementType;
use App\Models\PlayerAchievement;
use App\Models\Squad;
use App\Models\Student;
use App\Models\User;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class PlayerAchievementResource extends TenantResource
{
    protected static ?string $model = PlayerAchievement::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Rapor & Prestasi';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Data Prestasi';

    protected static ?string $modelLabel = 'Prestasi';

    protected static ?string $pluralModelLabel = 'Prestasi';

    protected static string $viewPermission = 'achievement.view';

    protected static ?string $createPermission = 'achievement.create';

    protected static ?string $updatePermission = 'achievement.update';

    protected static ?string $deletePermission = 'achievement.delete';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            Select::make('type')
                ->label('Jenis penerima')
                ->options([PlayerAchievement::TYPE_INDIVIDUAL => 'Individu', PlayerAchievement::TYPE_TEAM => 'Tim'])
                ->default(PlayerAchievement::TYPE_INDIVIDUAL)
                ->live()
                ->required()
                ->afterStateUpdated(function (Set $set): void {
                    $set('student_id', null);
                    $set('squad_id', null);
                }),
            Select::make('squad_id')
                ->label('Tim')
                ->options(fn (): array => Squad::query()->where('tenant_id', auth()->user()?->tenant_id)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->preload()
                ->required(fn (Get $get): bool => $get('type') === PlayerAchievement::TYPE_TEAM)
                ->visible(fn (Get $get): bool => $get('type') === PlayerAchievement::TYPE_TEAM),
            Select::make('student_id')
                ->label('Siswa')
                ->options(fn (): array => Student::query()->where('tenant_id', auth()->user()?->tenant_id)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->preload()
                ->required(fn (Get $get): bool => $get('type') === PlayerAchievement::TYPE_INDIVIDUAL)
                ->visible(fn (Get $get): bool => $get('type') === PlayerAchievement::TYPE_INDIVIDUAL),
            Select::make('achievement_type_id')->label('Jenis prestasi')->options(fn (): array => AchievementType::query()->where('tenant_id', auth()->user()?->tenant_id)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())->searchable()->preload()->required(),
            TextInput::make('title')->label('Judul')->required()->maxLength(200),
            TextInput::make('level')->label('Tingkat')->maxLength(100),
            TextInput::make('organizer')->label('Penyelenggara')->maxLength(150),
            TextInput::make('location')->label('Lokasi prestasi')->maxLength(200),
            DatePicker::make('achievement_date')->label('Tanggal')->required(),
            TextInput::make('rank')->label('Peringkat')->maxLength(50),
            FileUpload::make('certificate_path')
                ->label('Sertifikat')
                ->image()
                ->disk('s3')
                ->visibility('private')
                ->maxSize(ImageStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => ImageStorage::storeWithVisibility($file, 'students/certificates', 'private'))
                ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, 'students/certificates')),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('type')->label('Penerima')->formatStateUsing(fn (?string $state): ?string => $state === PlayerAchievement::TYPE_TEAM ? 'Tim' : 'Individu')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('squad.name')->label('Tim')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('student.name')->label('Siswa')->placeholder('-')->searchable()->sortable(),
                TextColumn::make('title')->label('Judul')->searchable()->sortable(),
                TextColumn::make('achievementType.name')->label('Jenis')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('achievement_date')->label('Tanggal')->date()->sortable(),
                TextColumn::make('rank')->label('Peringkat')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('viewCertificate')
                    ->label('Lihat sertifikat')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat sertifikat')
                    ->url(fn (PlayerAchievement $record): ?string => static::certificateUrl($record))
                    ->openUrlInNewTab()
                    ->visible(fn (PlayerAchievement $record): bool => static::canView($record) && filled($record->certificate_path)),
                EditAction::make()
                    ->label('Ubah Prestasi')
                    ->icon(Heroicon::OutlinedPencil)
                    ->iconButton()
                    ->tooltip('Ubah prestasi')
                    ->visible(fn (Model $record): bool => static::canEdit($record)),
                DeleteAction::make()
                    ->label('Hapus Prestasi')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus prestasi')
                    ->visible(fn (Model $record): bool => static::canDelete($record)),
            ]);
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    private static function certificateUrl(PlayerAchievement $record): ?string
    {
        $path = $record->certificate_path;

        if (blank($path)) {
            return null;
        }

        return str_ends_with(strtolower($path), '.webp')
            ? ImageStorage::temporaryUrl($path)
            : DocumentStorage::temporaryUrl($path);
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

            $query->where(function (Builder $scopeQuery) use ($coachProfileId): void {
                $scopeQuery
                    ->whereHas('student.squadMemberships.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId))
                    ->orWhereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
            });
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePlayerAchievements::route('/'),
        ];
    }
}
