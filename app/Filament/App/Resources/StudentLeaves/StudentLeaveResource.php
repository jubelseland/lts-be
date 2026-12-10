<?php

namespace App\Filament\App\Resources\StudentLeaves;

use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Resources\TenantResource;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentLeaveRequest;
use App\Models\StudentSquadMembership;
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
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class StudentLeaveResource extends TenantResource
{
    protected static ?string $model = StudentLeaveRequest::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Siswa';

    protected static ?int $navigationSort = 5;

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
                ->previewable(false)
                ->openable()
                ->maxSize(DocumentStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(DocumentStorage::acceptedMimeTypes())
                ->helperText(DocumentStorage::uploadHelperText())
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

        if ($record->status === 'approved' && $record->approval_source === 'auto') {
            return 'Disetujui otomatis';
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
            'Disetujui Coach', 'Disetujui Admin', 'Disetujui otomatis', 'Disetujui' => 'success',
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
                TextColumn::make('student_team')
                    ->label('Tim & kelompok usia')
                    ->state(fn (StudentLeaveRequest $record): ?string => static::studentTeamLabel($record))
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('start_date')->label('Mulai')->date()->sortable(),
                TextColumn::make('end_date')->label('Selesai')->date()->sortable(),
                TextColumn::make('reason')
                    ->label('Catatan')
                    ->limit(40)
                    ->wrap()
                    ->searchable()
                    ->placeholder('-'),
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
            ->groups([
                Group::make('student.name')
                    ->label('Siswa')
                    ->collapsible()
                    ->titlePrefixedWithLabel(false)
                    ->orderQueryUsing(fn (Builder $query): Builder => $query
                        ->reorder()
                        ->orderByRaw('MAX(student_leave_requests.created_at) OVER (PARTITION BY student_leave_requests.student_id) DESC')
                        ->orderBy('student_leave_requests.student_id')
                        ->orderByDesc('student_leave_requests.created_at')
                        ->orderByDesc('student_leave_requests.id')),
            ])
            ->defaultGroup('student.name')
            ->defaultSort('created_at', 'desc')
            ->groupingSettingsHidden()
            ->toolbarActions([
                Action::make('teamFilterInfo')
                    ->label('Keterangan filter tim siswa')
                    ->icon(Heroicon::OutlinedQuestionMarkCircle)
                    ->iconButton()
                    ->tooltip('Mengikuti tim siswa saat ini. Jika siswa pindah tim, riwayat izin ikut muncul pada tim barunya. Tim saat pengajuan tidak disimpan.')
                    ->extraAttributes(['class' => 'ssb-student-team-help-action']),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status persetujuan')
                    ->options(static::statusOptions()),
                SelectFilter::make('age_group')
                    ->label('Kelompok usia')
                    ->options(fn (): array => StudentResource::ageGroupOptions())
                    ->query(fn (Builder $query, array $data): Builder => static::applyAgeGroupFilter($query, $data['value'] ?? null)),
                static::squadFilter(),
                static::dateRangeFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Medium)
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
        $coachProfileId = null;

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

        $query->select([
            'student_leave_requests.id',
            'student_leave_requests.tenant_id',
            'student_leave_requests.student_id',
            'student_leave_requests.start_date',
            'student_leave_requests.end_date',
            'student_leave_requests.reason',
            'student_leave_requests.attachment_path',
            'student_leave_requests.status',
            'student_leave_requests.coach_reviewed_by',
            'student_leave_requests.coach_reviewed_at',
            'student_leave_requests.coach_review_notes',
            'student_leave_requests.admin_reviewed_by',
            'student_leave_requests.admin_reviewed_at',
            'student_leave_requests.admin_review_notes',
            'student_leave_requests.auto_approve_at',
            'student_leave_requests.approval_source',
            'student_leave_requests.created_at',
            'student_leave_requests.updated_at',
        ]);

        if ($coachProfileId !== null) {
            $query->withExists([
                'student as coach_accessible' => function (Builder $studentQuery) use ($coachProfileId): void {
                    $studentQuery->whereHas('squadMemberships', function (Builder $membershipQuery) use ($coachProfileId): void {
                        $membershipQuery
                            ->where('status', 'active')
                            ->whereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                                ->active()
                                ->where('coach_profile_id', $coachProfileId));
                    });
                },
            ]);
        }

        return $query
            ->with([
                'student:id,name',
                'student.squadMemberships' => function (HasMany $membershipQuery): void {
                    $membershipQuery
                        ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                        ->orderByDesc('starts_at')
                        ->with('squad:id,name,age_class_id', 'squad.ageClass:id,name,age');
                },
                'coachReviewedBy:id,email',
                'adminReviewedBy:id,email',
            ])
            ->orderByDesc('student_leave_requests.created_at')
            ->orderByDesc('student_leave_requests.id');
    }

    private static function studentTeamLabel(StudentLeaveRequest $record): ?string
    {
        $squad = $record->student?->squadMemberships->first()?->squad;
        $ageClass = $squad?->ageClass;

        if ($squad === null) {
            return null;
        }

        $ageClassLabel = $ageClass?->name;

        if ($ageClass?->age !== null) {
            $ageClassLabel .= sprintf(' (U-%d)', $ageClass->age);
        }

        return filled($ageClassLabel) ? sprintf('%s · %s', $squad->name, $ageClassLabel) : $squad->name;
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Periode izin')
            ->schema([
                DatePicker::make('date_from')->label('Tanggal mulai')->native(false),
                DatePicker::make('date_until')->label('Tanggal sampai')->native(false)->afterOrEqual('date_from'),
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

        return ['Periode izin: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
    }

    public static function squadFilter(): SelectFilter
    {
        return SelectFilter::make('squad_id')
            ->label('Tim siswa saat ini')
            ->options(fn (): array => static::squadOptions())
            ->searchable()
            ->preload()
            ->query(fn (Builder $query, array $data): Builder => static::applySquadFilter($query, $data['value'] ?? null));
    }

    /** @return array<string, string> */
    public static function squadOptions(): array
    {
        $user = auth()->user();
        $tenantId = $user instanceof User ? $user->tenant_id : null;

        if ($tenantId === null) {
            return [];
        }

        return Squad::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('memberships', fn (Builder $query): Builder => $query->where('status', 'active'))
            ->when($user instanceof User && static::isCoachScoped($user), function (Builder $query) use ($user): void {
                $coachProfileId = $user->coachProfile?->getKey();

                if ($coachProfileId === null) {
                    $query->whereKey('__no_coach_scope__');

                    return;
                }

                $query->whereHas('coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                    ->active()
                    ->where('coach_profile_id', $coachProfileId));
            })
            ->with('ageClass:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'age_class_id'])
            ->mapWithKeys(fn (Squad $squad): array => [
                $squad->getKey() => $squad->ageClass === null
                    ? $squad->name
                    : "{$squad->name} — {$squad->ageClass->name}",
            ])
            ->all();
    }

    public static function applyAgeGroupFilter(Builder $query, ?string $ageGroup): Builder
    {
        if (blank($ageGroup)) {
            return $query;
        }

        return $query->whereHas('student', fn (Builder $studentQuery): Builder => StudentResource::applyAgeGroupFilter($studentQuery, $ageGroup));
    }

    public static function applySquadFilter(Builder $query, ?string $squadId): Builder
    {
        if (blank($squadId)) {
            return $query;
        }

        return $query->whereHas('student.squadMemberships', fn (Builder $membershipQuery): Builder => $membershipQuery
            ->where('status', 'active')
            ->where('squad_id', $squadId));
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

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageStudentLeaves::route('/'),
        ];
    }
}
