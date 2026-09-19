<?php

namespace App\Filament\App\Resources\PlayerReports;

use App\Filament\App\Resources\TenantResource;
use App\Models\PlayerReport;
use App\Models\Student;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Services\PlayerReportService;
use App\Support\DocumentStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class PlayerReportResource extends TenantResource
{
    protected static ?string $model = PlayerReport::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Rapor & Prestasi';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Data Rapor';

    protected static ?string $modelLabel = 'Rapor';

    protected static ?string $pluralModelLabel = 'Rapor';

    protected static string $viewPermission = 'report.view';

    protected static ?string $createPermission = 'report.create';

    protected static ?string $updatePermission = 'report.update';

    protected static ?string $deletePermission = 'report.delete';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            Select::make('student_id')->label('Siswa')->options(fn (): array => Student::query()->where('tenant_id', auth()->user()?->tenant_id)->orderBy('name')->pluck('name', 'id')->all())->searchable()->preload()->required(),
            Select::make('training_period_id')->label('Periode akademik')->options(fn (): array => TrainingPeriod::query()->where('tenant_id', auth()->user()?->tenant_id)->orderByDesc('start_date')->pluck('name', 'id')->all())->searchable()->preload()->required(),
            FileUpload::make('file_path')
                ->label('File rapor')
                ->disk('s3')
                ->visibility('private')
                ->maxSize(DocumentStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(DocumentStorage::acceptedMimeTypes())
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => DocumentStorage::store($file, 'students/reports'))
                ->dehydrateStateUsing(fn (mixed $state): mixed => DocumentStorage::guardPath($state, 'students/reports'))
                ->storeFileNamesIn('original_name')
                ->required(fn (string $operation): bool => $operation === 'create'),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.name')->label('Siswa')->searchable()->sortable(),
                TextColumn::make('trainingPeriod.name')->label('Periode')->searchable()->sortable(),
                TextColumn::make('original_name')->label('Nama file'),
            ])
            ->filters([
                static::periodFilter(),
            ])
            ->recordActions([
                Action::make('viewReport')
                    ->label('Lihat Rapor')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat Rapor')
                    ->url(fn (PlayerReport $record): ?string => DocumentStorage::temporaryUrl($record->file_path, $record->original_name, $record->mime_type))
                    ->openUrlInNewTab()
                    ->visible(fn (PlayerReport $record): bool => static::canView($record) && filled($record->file_path)),
                Action::make('editReport')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit Rapor')
                    ->schema(static::formComponents())
                    ->fillForm(fn (PlayerReport $record): array => $record->only(['student_id', 'training_period_id', 'file_path']))
                    ->visible(fn (PlayerReport $record): bool => static::canEdit($record))
                    ->action(function (PlayerReport $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        app(PlayerReportService::class)->update($user, $record, $data);
                        Notification::make()->success()->title('Rapor diperbarui')->send();
                    }),
                DeleteAction::make()
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus Rapor')
                    ->visible(fn (PlayerReport $record): bool => static::canDelete($record)),
            ]);
    }

    public static function periodFilter(): SelectFilter
    {
        return SelectFilter::make('training_period_id')
            ->label('Periode rapor')
            ->options(fn (): array => TrainingPeriod::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->orderByDesc('start_date')
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all())
            ->searchable()
            ->preload();
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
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

            $query->whereHas('student.squadMemberships.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePlayerReports::route('/'),
        ];
    }
}
