<?php

namespace App\Filament\App\Resources\EmployeeLeaves;

use App\Actions\Leave\ReviewEmployeeLeave;
use App\Filament\App\Resources\TenantResource;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\Role;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Services\EmployeeLeaveService;
use App\Support\DocumentStorage;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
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
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/** @extends TenantResource<EmployeeLeaveRequest> */
class EmployeeLeaveResource extends TenantResource
{
    protected static ?string $model = EmployeeLeaveRequest::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string | UnitEnum | null $navigationGroup = 'Personel';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Daftar Izin Official & Pelatih';

    protected static ?string $modelLabel = 'Izin Official & Pelatih';

    protected static ?string $pluralModelLabel = 'Izin dan Cuti Official & Pelatih';

    protected static string $viewPermission = 'employee_leave.view';

    protected static ?string $createPermission = 'employee_leave.create';

    protected static ?string $updatePermission = 'employee_leave.approve';

    protected static array $formFields = ['employee_id' => ['type' => 'relation', 'model' => 'App\Models\Employee', 'display' => 'full_name'], 'leave_type' => 'select', 'start_date' => 'date', 'end_date' => 'date', 'reason' => 'textarea', 'status' => 'badge', 'review_notes' => 'textarea'];

    protected static array $tableFields = ['employee.full_name' => 'text', 'leave_type' => 'badge', 'start_date' => 'date', 'end_date' => 'date', 'status' => 'badge', 'review_notes' => 'text'];

    protected static array $filters = ['status' => ['submitted' => 'Diajukan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak']];

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('employee.full_name')
                    ->label('Nama')
                    ->description(fn (EmployeeLeaveRequest $record): string => $record->employee?->employee_number ?? '-')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('role_name')
                    ->label('Peran')
                    ->state(fn (EmployeeLeaveRequest $record): string => static::employeeRoleLabel($record))
                    ->badge()
                    ->color(fn (string $state): string => $state === '-' ? 'gray' : 'info'),
                TextColumn::make('leave_type')
                    ->label('Jenis')
                    ->formatStateUsing(fn (?string $state): string => EmployeeLeaveRequest::typeLabel($state))
                    ->badge(),
                TextColumn::make('start_date')
                    ->label('Mulai')
                    ->date('d M Y')
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('end_date')
                    ->label('Selesai')
                    ->date('d M Y')
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('reason')
                    ->label('Alasan')
                    ->limit(45)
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
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): string => static::statusLabels()[$state] ?? '-')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'approved' => 'success',
                        'rejected' => 'danger',
                        'submitted' => 'warning',
                        default => 'gray',
                    })
                    ->icon(fn (?string $state): ?Heroicon => match ($state) {
                        'approved' => Heroicon::OutlinedCheckCircle,
                        'rejected' => Heroicon::OutlinedXCircle,
                        'submitted' => Heroicon::OutlinedClock,
                        default => null,
                    }),
                TextColumn::make('review_notes')
                    ->label('Catatan review')
                    ->limit(40)
                    ->wrap()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reviewer_name')
                    ->label('Direview oleh')
                    ->state(fn (EmployeeLeaveRequest $record): string => $record->reviewedBy?->email ?? '-')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reviewed_at')
                    ->label('Waktu review')
                    ->dateTime('d M Y, H:i')
                    ->timezone(fn (): string => static::tenantTimezone())
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->groups([
                Group::make('employee.full_name')
                    ->label('Nama')
                    ->collapsible()
                    ->titlePrefixedWithLabel(false)
                    ->orderQueryUsing(fn (Builder $query): Builder => $query
                        ->reorder()
                        ->orderByRaw('MAX(employee_leave_requests.created_at) OVER (PARTITION BY employee_leave_requests.employee_id) DESC')
                        ->orderBy('employee_leave_requests.employee_id')
                        ->orderByDesc('employee_leave_requests.created_at')
                        ->orderByDesc('employee_leave_requests.id')),
            ])
            ->defaultGroup('employee.full_name')
            ->defaultSort('created_at', 'desc')
            ->groupingSettingsHidden()
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(static::$filters['status']),
                SelectFilter::make('leave_type')
                    ->label('Jenis izin')
                    ->options(EmployeeLeaveRequest::typeOptions()),
                static::periodFilter(),
                static::employeeRoleFilter(),
                static::dateRangeFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Medium)
            ->recordActions([
                ViewAction::make()
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat detail izin')
                    ->visible(fn (EmployeeLeaveRequest $record): bool => static::canView($record)),
                Action::make('viewAttachment')
                    ->label('Lihat lampiran')
                    ->icon(Heroicon::OutlinedPaperClip)
                    ->iconButton()
                    ->tooltip('Lihat lampiran')
                    ->url(fn (EmployeeLeaveRequest $record): ?string => static::attachmentUrl($record))
                    ->openUrlInNewTab()
                    ->visible(fn (EmployeeLeaveRequest $record): bool => static::canView($record) && filled($record->attachment_path)),
                Action::make('approve')
                    ->label('Setujui')
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->tooltip('Setujui izin')
                    ->requiresConfirmation()
                    ->schema([Textarea::make('review_notes')->label('Catatan review')->rows(3)->nullable()])
                    ->visible(fn (EmployeeLeaveRequest $record): bool => static::canReview($record, true))
                    ->action(function (EmployeeLeaveRequest $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canReview($record, true), 403);

                        app(ReviewEmployeeLeave::class)($record, $user, true, $data['review_notes'] ?? null);

                        Notification::make()->success()->title('Izin Official disetujui')->send();
                    }),
                Action::make('reject')
                    ->label('Tolak')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Tolak izin')
                    ->requiresConfirmation()
                    ->schema([Textarea::make('review_notes')->label('Alasan penolakan')->required()->rows(3)])
                    ->visible(fn (EmployeeLeaveRequest $record): bool => static::canReview($record, false))
                    ->action(function (EmployeeLeaveRequest $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canReview($record, false), 403);

                        app(ReviewEmployeeLeave::class)($record, $user, false, $data['review_notes'] ?? null);

                        Notification::make()->success()->title('Izin Official ditolak')->send();
                    }),
            ])
            ->poll('10s');
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Rentang tanggal')
            ->schema([
                DatePicker::make('date_from')
                    ->label('Dari tanggal')
                    ->native(false),
                DatePicker::make('date_until')
                    ->label('Sampai tanggal')
                    ->native(false)
                    ->afterOrEqual('date_from'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter($query, $data))
            ->indicateUsing(function (array $data): string {
                $from = $data['date_from'] ?? null;
                $until = $data['date_until'] ?? null;
                $formatDate = fn (mixed $date): string => filled($date)
                    ? Carbon::parse((string) $date)->format('d/m/Y')
                    : '-';

                return 'Periode: ' . $formatDate($from) . ' s.d. ' . $formatDate($until);
            });
    }

    public static function periodFilter(): SelectFilter
    {
        return SelectFilter::make('training_period_id')
            ->label('Periode')
            ->options(fn (): array => TrainingPeriod::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->orderByDesc('start_date')
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all())
            ->default(fn (): ?string => static::activeTrainingPeriod()?->getKey())
            ->searchable()
            ->preload()
            ->query(fn (Builder $query, array $data): Builder => static::applyPeriodFilter($query, $data['value'] ?? null));
    }

    public static function activeTrainingPeriod(): ?TrainingPeriod
    {
        $tenantId = auth()->user()?->tenant_id;

        if ($tenantId === null) {
            return null;
        }

        return TrainingPeriod::query()
            ->where('tenant_id', $tenantId)
            ->active()
            ->orderByDesc('start_date')
            ->first();
    }

    /**
     * @param  Builder<EmployeeLeaveRequest>  $query
     * @return Builder<EmployeeLeaveRequest>
     */
    public static function applyPeriodFilter(Builder $query, ?string $periodId): Builder
    {
        if (blank($periodId)) {
            return $query;
        }

        $period = TrainingPeriod::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->find($periodId);

        if ($period === null) {
            return $query->whereKey('__no_training_period__');
        }

        return $query
            ->whereDate('end_date', '>=', $period->start_date->toDateString())
            ->whereDate('start_date', '<=', $period->end_date->toDateString());
    }

    /**
     * @param  Builder<EmployeeLeaveRequest>  $query
     * @return Builder<EmployeeLeaveRequest>
     */
    public static function applyEmployeeRoleFilter(Builder $query, ?string $roleId): Builder
    {
        if (blank($roleId)) {
            return $query;
        }

        return $query->whereHas('employee.user', function (Builder $userQuery) use ($roleId): void {
            $userQuery->whereExists(function (QueryBuilder $roleQuery) use ($roleId): void {
                $roleQuery
                    ->selectRaw('1')
                    ->from('user_roles')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->whereColumn('user_roles.user_id', 'users.id')
                    ->where('user_roles.role_id', $roleId)
                    ->where('roles.tenant_id', auth()->user()?->tenant_id)
                    ->whereNotIn('roles.code', ['admin', 'siswa']);
            });
        });
    }

    /**
     * @param  Builder<EmployeeLeaveRequest>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<EmployeeLeaveRequest>
     */
    public static function applyDateRangeFilter(Builder $query, array $data): Builder
    {
        $from = $data['date_from'] ?? $data['from'] ?? null;
        $until = $data['date_until'] ?? $data['until'] ?? null;

        return $query
            ->when(filled($from), fn (Builder $query): Builder => $query->where('end_date', '>=', $from))
            ->when(filled($until), fn (Builder $query): Builder => $query->where('start_date', '<=', $until));
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return static::$filters['status'];
    }

    public static function getNavigationBadge(): ?string
    {
        $submittedCount = static::getEloquentQuery()
            ->where('status', 'submitted')
            ->count();

        return $submittedCount > 0 ? (string) $submittedCount : null;
    }

    public static function getNavigationBadgeColor(): string | array | null
    {
        return 'warning';
    }

    private static function employeeRoleLabel(EmployeeLeaveRequest $record): string
    {
        $employee = $record->employee;

        if (! $employee instanceof Employee) {
            return '-';
        }

        $roleNames = $employee->user?->roles
            ->reject(fn (Role $role): bool => in_array($role->code, ['admin', 'siswa'], true))
            ->pluck('name')
            ->filter()
            ->values()
            ->all() ?? [];

        if ($roleNames !== []) {
            return implode(', ', $roleNames);
        }

        return $employee->coachProfile !== null ? 'Pelatih' : 'Official';
    }

    private static function attachmentUrl(EmployeeLeaveRequest $record): ?string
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

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::createFormComponents());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('employee.full_name')
                ->label('Official'),
            TextEntry::make('leave_type')
                ->label('Jenis izin')
                ->formatStateUsing(fn (?string $state): string => EmployeeLeaveRequest::typeLabel($state))
                ->badge(),
            TextEntry::make('start_date')
                ->label('Mulai')
                ->date('d/m/Y'),
            TextEntry::make('end_date')
                ->label('Selesai')
                ->date('d/m/Y'),
            TextEntry::make('reason')
                ->label('Alasan')
                ->columnSpanFull(),
            TextEntry::make('attachment_path')
                ->label('Lampiran')
                ->formatStateUsing(fn (?string $state): string => filled($state) ? 'Tersedia' : '-')
                ->placeholder('-'),
            TextEntry::make('status')
                ->label('Status')
                ->formatStateUsing(fn (?string $state): string => static::statusLabels()[$state] ?? '-')
                ->badge(),
            TextEntry::make('review_notes')
                ->label('Catatan review')
                ->placeholder('-')
                ->columnSpanFull(),
        ]);
    }

    /** @return array<int, Component> */
    public static function createFormComponents(): array
    {
        return [
            Select::make('employee_id')
                ->label('Official')
                ->options(fn (): array => Employee::query()
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->orderBy('full_name')
                    ->pluck('full_name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->native(false)
                ->visible(fn (): bool => auth()->user()?->hasRole('admin') === true)
                ->required(fn (): bool => auth()->user()?->hasRole('admin') === true)
                ->placeholder('Pilih Official/Pelatih'),
            Select::make('leave_type')
                ->label('Jenis izin')
                ->options(EmployeeLeaveRequest::typeOptions())
                ->default(EmployeeLeaveRequest::TYPE_PERMISSION)
                ->required(),
            DatePicker::make('start_date')->label('Mulai')->native(false)->required(),
            DatePicker::make('end_date')->label('Selesai')->native(false)->required()->afterOrEqual('start_date'),
            Textarea::make('reason')->label('Alasan')->required()->rows(3),
            FileUpload::make('attachment_path')
                ->label('Lampiran')
                ->disk('s3')
                ->visibility('private')
                ->nullable()
                ->previewable(false)
                ->helperText('Opsional. Dapat berupa dokumen atau gambar. ' . DocumentStorage::uploadHelperText())
                ->imagePreviewHeight('320px')
                ->openable()
                ->maxSize(DocumentStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(DocumentStorage::acceptedMimeTypes())
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => DocumentStorage::store($file, 'employees/leaves'))
                ->dehydrateStateUsing(fn (mixed $state): mixed => DocumentStorage::guardPath($state, 'employees/leaves')),
        ];
    }

    /** @return Builder<EmployeeLeaveRequest> */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->hasRole('admin') && ! $user->hasPermission('employee_leave.view')) {
            return EmployeeLeaveRequest::query()->whereKey('__no_leave_access__');
        }

        return app(EmployeeLeaveService::class)
            ->queryForWeb($user)
            ->with([
                'employee:id,user_id,employee_number,full_name',
                'employee.user:id,tenant_id',
                'employee.user.roles:id,tenant_id,code,name',
                'employee.coachProfile:id,employee_id',
                'reviewedBy:id,email',
            ])
            ->orderByDesc('employee_leave_requests.created_at')
            ->orderByDesc('employee_leave_requests.id');
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->tenant_id !== null
            && (string) $record->getAttribute('tenant_id') === (string) $user->tenant_id;
    }

    private static function canReview(Model $record, bool $approve): bool
    {
        $user = auth()->user();
        $permission = $approve ? 'employee_leave.approve' : 'employee_leave.reject';

        return $user instanceof User
            && (string) $record->getAttribute('tenant_id') === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission($permission))
            && $record->getAttribute('status') === 'submitted';
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEmployeeLeaves::route('/'),
        ];
    }
}
