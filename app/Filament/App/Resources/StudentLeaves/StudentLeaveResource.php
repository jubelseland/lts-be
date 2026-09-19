<?php

namespace App\Filament\App\Resources\StudentLeaves;

use App\Filament\App\Resources\TenantResource;
use App\Models\Student;
use App\Models\StudentLeaveRequest;
use App\Models\User;
use App\Support\DocumentStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class StudentLeaveResource extends TenantResource
{
    protected static ?string $model = StudentLeaveRequest::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Siswa';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Izin Siswa';

    protected static ?string $modelLabel = 'Izin Siswa';

    protected static ?string $pluralModelLabel = 'Izin Siswa';

    protected static string $viewPermission = 'student_leave.view';

    protected static ?string $updatePermission = null;

    protected static array $tableFields = ['student.name' => 'text', 'start_date' => 'date', 'end_date' => 'date', 'status' => 'badge'];

    protected static array $filters = ['status' => ['submitted' => 'Diajukan', 'coach_approved' => 'Menunggu Admin', 'approved' => 'Disetujui', 'rejected' => 'Ditolak']];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            Select::make('student_id')
                ->label('Siswa')
                ->options(fn (): array => Student::query()
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required()
                ->disabled()
                ->dehydrated(false)
                ->helperText('Siswa tidak dapat diubah dari formulir ini.'),
            DatePicker::make('start_date')
                ->label('Tanggal mulai')
                ->native(false)
                ->required(),
            DatePicker::make('end_date')
                ->label('Tanggal selesai')
                ->native(false)
                ->required()
                ->afterOrEqual('start_date'),
            Textarea::make('reason')
                ->label('Alasan')
                ->required()
                ->minLength(3)
                ->maxLength(2000)
                ->rows(4),
            Select::make('status')
                ->label('Status')
                ->options(static::statusOptions())
                ->required()
                ->disabled()
                ->dehydrated(false),
            Textarea::make('coach_review_notes')
                ->label('Catatan review pelatih')
                ->disabled()
                ->dehydrated(false)
                ->rows(3),
            Textarea::make('admin_review_notes')
                ->label('Catatan review admin')
                ->disabled()
                ->dehydrated(false)
                ->rows(3),
            FileUpload::make('attachment_path')
                ->label('Lampiran')
                ->disk('s3')
                ->visibility('private')
                ->imagePreviewHeight('320px')
                ->openable()
                ->maxSize(DocumentStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(DocumentStorage::acceptedMimeTypes())
                ->disabled()
                ->dehydrated(false)
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => DocumentStorage::store($file, 'students/leaves'))
                ->dehydrateStateUsing(fn (mixed $state): mixed => DocumentStorage::guardPath($state, 'students/leaves')),
        ];
    }

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return static::$filters['status'];
    }

    private static function approvalLabel(StudentLeaveRequest $record): string
    {
        if ($record->status === 'submitted') {
            return 'Menunggu Persetujuan';
        }

        if ($record->status === 'coach_approved') {
            return 'Disetujui Coach';
        }

        if ($record->admin_reviewed_at !== null) {
            return $record->status === 'approved' ? 'Disetujui Admin' : 'Ditolak Admin';
        }

        if ($record->coach_reviewed_at !== null) {
            return $record->status === 'rejected' ? 'Ditolak Coach' : 'Disetujui Coach';
        }

        return $record->status === 'approved' ? 'Disetujui' : 'Ditolak';
    }

    private static function approvalColor(StudentLeaveRequest $record): string
    {
        return match (static::approvalLabel($record)) {
            'Disetujui Coach', 'Disetujui Admin', 'Disetujui' => 'success',
            'Ditolak Coach', 'Ditolak Admin', 'Ditolak' => 'danger',
            'Menunggu Persetujuan' => 'warning',
            default => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('student.name')->label('Siswa')->searchable()->sortable(),
                TextColumn::make('start_date')->label('Mulai')->date()->sortable(),
                TextColumn::make('end_date')->label('Selesai')->date()->sortable(),
                TextColumn::make('approval_status')
                    ->label('Persetujuan')
                    ->state(fn (StudentLeaveRequest $record): string => static::approvalLabel($record))
                    ->badge()
                    ->color(fn (StudentLeaveRequest $record): string => static::approvalColor($record)),
                TextColumn::make('coachReviewedBy.email')
                    ->label('Direview Coach')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('adminReviewedBy.email')
                    ->label('Direview Admin')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('coach_reviewed_at')
                    ->label('Waktu review Coach')
                    ->dateTime('d M Y, H:i')
                    ->timezone(fn (): string => static::tenantTimezone())
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('admin_reviewed_at')
                    ->label('Waktu review Admin')
                    ->dateTime('d M Y, H:i')
                    ->timezone(fn (): string => static::tenantTimezone())
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('coach_review_notes')
                    ->label('Catatan review Coach')
                    ->limit(40)
                    ->wrap()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('admin_review_notes')
                    ->label('Catatan review Admin')
                    ->limit(40)
                    ->wrap()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('attachment_path')
                    ->label('Lampiran')
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? 'Tersedia' : '-')
                    ->icon(fn (?string $state): ?Heroicon => filled($state) ? Heroicon::OutlinedPaperClip : null)
                    ->color(fn (?string $state): string => filled($state) ? 'info' : 'gray')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(static::statusOptions()),
                static::dateRangeFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Small)
            ->recordActions([
                ViewAction::make()
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat detail izin')
                    ->visible(fn (StudentLeaveRequest $record): bool => static::canView($record)
                        && $record->getAttribute('status') === 'approved'),
                Action::make('viewAttachment')
                    ->label('Lihat lampiran')
                    ->icon(Heroicon::OutlinedPaperClip)
                    ->iconButton()
                    ->tooltip('Lihat lampiran')
                    ->url(fn (StudentLeaveRequest $record): ?string => static::attachmentUrl($record))
                    ->openUrlInNewTab()
                    ->visible(fn (StudentLeaveRequest $record): bool => static::canView($record) && filled($record->attachment_path)),
            ])
            ->poll('10s');
    }

    private static function attachmentUrl(StudentLeaveRequest $record): ?string
    {
        $path = $record->attachment_path;

        if (blank($path)) {
            return null;
        }

        if (! static::isImageAttachment($path)) {
            return DocumentStorage::temporaryUrl($path);
        }

        return DocumentStorage::temporaryUrl($path, basename($path), static::imageAttachmentMimeType($path));
    }

    private static function isImageAttachment(string $path): bool
    {
        return Str::endsWith(Str::lower($path), ['.jpg', '.jpeg', '.png', '.webp', '.gif']);
    }

    private static function imageAttachmentMimeType(string $path): string
    {
        return match (Str::lower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            default => 'image/webp',
        };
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

            $query->whereHas('student.squadMemberships', function (Builder $membershipQuery) use ($coachProfileId): void {
                $membershipQuery
                    ->where('status', 'active')
                    ->whereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                        ->active()
                        ->where('coach_profile_id', $coachProfileId));
            });
        }

        return $query->with(['student', 'coachReviewedBy', 'adminReviewedBy']);
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Rentang tanggal')
            ->schema([
                DatePicker::make('date_from')->label('Dari tanggal')->native(false),
                DatePicker::make('date_until')->label('Sampai tanggal')->native(false)->afterOrEqual('date_from'),
            ])
            ->columns(1)
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter($query, $data))
            ->indicateUsing(fn (array $data): array => static::dateRangeIndicators($data));
    }

    /** @param array<string, mixed>|string|null $dateFrom */
    public static function applyDateRangeFilter(Builder $query, array | string | null $dateFrom, ?string $dateUntil = null): Builder
    {
        if (is_array($dateFrom)) {
            $data = $dateFrom;
            $dateFrom = $data['date_from'] ?? $data['from'] ?? null;
            $dateUntil = $data['date_until'] ?? $data['until'] ?? null;
        }

        return $query->when(
            filled($dateFrom) || filled($dateUntil),
            fn (Builder $leaveQuery): Builder => $leaveQuery
                ->when(filled($dateFrom), fn (Builder $query): Builder => $query->whereDate('end_date', '>=', $dateFrom))
                ->when(filled($dateUntil), fn (Builder $query): Builder => $query->whereDate('start_date', '<=', $dateUntil)),
        );
    }

    public static function applyStatusFilter(Builder $query, ?string $status): Builder
    {
        return $query->when(filled($status), fn (Builder $statusQuery): Builder => $statusQuery->where('status', $status));
    }

    /** @return array<int, string> */
    private static function dateRangeIndicators(array $data): array
    {
        $from = $data['date_from'] ?? null;
        $until = $data['date_until'] ?? null;

        if (blank($from) && blank($until)) {
            return [];
        }

        return ['Tanggal: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageStudentLeaves::route('/'),
        ];
    }
}
