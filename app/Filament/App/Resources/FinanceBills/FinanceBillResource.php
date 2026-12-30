<?php

namespace App\Filament\App\Resources\FinanceBills;

use App\Actions\Finance\CancelFinanceBill;
use App\Actions\Finance\CreateFinanceBill;
use App\Filament\App\Resources\TenantResource;
use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Support\StudentValueLabel;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;
use UnitEnum;

/**
 * @extends \App\Filament\App\Resources\TenantResource<FinanceBill>
 */
class FinanceBillResource extends TenantResource
{
    protected static ?string $model = FinanceBill::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Tagihan Siswa';

    protected static ?string $modelLabel = 'Tagihan Siswa';

    protected static ?string $pluralModelLabel = 'Tagihan Siswa';

    protected static string $viewPermission = 'finance_bill.view';

    protected static ?string $createPermission = 'finance_bill.create';

    protected static ?string $updatePermission = 'finance_bill.update';

    protected static array $formFields = ['invoice_number' => ['type' => 'badge', 'label' => 'Nomor invoice'], 'student_id' => ['type' => 'relation', 'model' => 'Student', 'display' => 'name'], 'bill_type_id' => ['type' => 'relation', 'model' => 'BillType', 'display' => 'name'], 'title_id' => 'text', 'original_amount' => 'number', 'discount_amount' => 'number', 'amount_due' => 'number', 'issued_at' => 'datetime', 'due_date' => 'date', 'status' => 'text', 'notes_id' => 'textarea'];

    protected static array $tableFields = ['invoice_number' => 'text', 'student.name' => 'text', 'billType.name' => 'text', 'amount_due' => 'text', 'due_date' => 'date', 'status' => 'badge'];

    protected static array $filters = [];

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('invoice_number')->label('Nomor invoice')->searchable()->sortable(),
                TextColumn::make('student.student_code')->label('Kode siswa')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('student.name')->label('Siswa')->searchable()->sortable(),
                TextColumn::make('billType.name')->label('Jenis tagihan')->searchable()->sortable(),
                TextColumn::make('trainingPeriod.name')
                    ->label('Periode akademik')
                    ->state(fn (FinanceBill $record): string => $record->trainingPeriod?->name ?? '—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title_id')->label('Judul tagihan')->state(fn (FinanceBill $record): ?string => $record->title_id)->searchable(false)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('original_amount')
                    ->label('Nominal awal')
                    ->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.'))
                    ->toggleable(),
                TextColumn::make('discount_amount')
                    ->label('Potongan beasiswa')
                    ->formatStateUsing(fn (mixed $state): string => (float) $state > 0 ? '-Rp' . number_format((float) $state, 0, ',', '.') : '—')
                    ->color(fn (mixed $state): ?string => (float) $state > 0 ? 'success' : null)
                    ->toggleable(),
                TextColumn::make('amount_due')->label('Jumlah tagihan')->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.')),
                TextColumn::make('payments_sum_amount_paid')
                    ->label('Sudah dibayar')
                    ->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.')),
                TextColumn::make('outstanding_amount')
                    ->label('Sisa tagihan')
                    ->state(fn (FinanceBill $record): float => max((float) $record->amount_due - (float) ($record->payments_sum_amount_paid ?? 0), 0))
                    ->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.')),
                TextColumn::make('due_date')->label('Jatuh tempo')->date(),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state, FinanceBill $record): ?string => StudentValueLabel::status(static::effectiveStatus($record)))
                    ->badge()
                    ->color(fn (?string $state, FinanceBill $record): string => static::statusColor(static::effectiveStatus($record))),
            ])
            ->groups([
                Group::make('student.name')
                    ->label('Siswa')
                    ->collapsible()
                    ->titlePrefixedWithLabel(false)
                    ->orderQueryUsing(fn (Builder $query): Builder => $query
                        ->reorder()
                        ->orderByRaw('MAX(finance_bills.created_at) OVER (PARTITION BY finance_bills.student_id) DESC')
                        ->orderBy('finance_bills.student_id')),
            ])
            ->defaultGroup('student.name')
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByDesc('finance_bills.created_at')
                ->orderByDesc('finance_bills.id'))
            ->groupingSettingsHidden()
            ->filters([
                static::periodFilter(),
                static::statusFilter(),
                static::billTypeFilter(),
                static::ageClassFilter(),
                static::squadFilter(),
                static::dueDateRangeFilter(),
                static::issuedDateRangeFilter(),
            ])
            ->filtersTriggerAction(fn (Action $action): Action => $action->hidden())
            ->filtersLayout(FiltersLayout::Modal)
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->filtersFormWidth(Width::TwoExtraLarge)
            ->filtersFormMaxHeight('80vh')
            ->recordActions([
                Action::make('editDetails')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit tagihan')
                    ->schema([
                        TextInput::make('title_id')->label('Judul')->required()->maxLength(200),
                        DatePicker::make('due_date')->label('Jatuh tempo')->nullable(),
                        Textarea::make('notes_id')->label('Catatan')->rows(3),
                    ])
                    ->fillForm(fn (FinanceBill $record): array => $record->only(['title_id', 'due_date', 'notes_id']))
                    ->visible(fn (FinanceBill $record): bool => ! in_array($record->status, ['paid', 'cancelled'], true) && static::canEdit($record))
                    ->action(function (FinanceBill $record, array $data): void {
                        abort_unless(static::canEdit($record), 403);
                        $record->update($data);
                    }),
                Action::make('cancel')
                    ->label('Batalkan')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Batalkan tagihan')
                    ->requiresConfirmation()
                    ->visible(fn (FinanceBill $record): bool => ! in_array($record->status, ['paid', 'partially_paid', 'cancelled'], true) && self::canCancel())
                    ->action(function (FinanceBill $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        app(CancelFinanceBill::class)($user, $record);
                        Notification::make()->success()->title('Tagihan dibatalkan')->send();
                    }),
                Action::make('receipt')
                    ->label('Kwitansi')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->iconButton()
                    ->tooltip('Lihat kwitansi')
                    ->url(fn (FinanceBill $record): string => route('finance-bills.receipt.pdf', ['bill' => $record]))
                    ->openUrlInNewTab()
                    ->visible(fn (FinanceBill $record): bool => $record->status === 'paid' && static::canView($record)),
            ]);
    }

    /** @return array<int, Component> */
    public static function createFormComponents(): array
    {
        return [
            Select::make('recipient_type')
                ->label('Penerima tagihan')
                ->options([
                    CreateFinanceBill::TARGET_INDIVIDUAL => 'Satu siswa',
                    CreateFinanceBill::TARGET_ALL => 'Semua siswa',
                    CreateFinanceBill::TARGET_AGE_CLASS => 'Kelompok usia tertentu',
                    CreateFinanceBill::TARGET_SQUAD => 'Kelas tertentu',
                ])
                ->default(CreateFinanceBill::TARGET_INDIVIDUAL)
                ->live()
                ->required(),
            Select::make('student_id')
                ->label('Siswa')
                ->options(fn (): array => Student::query()
                    ->where('tenant_id', self::currentTenantId())
                    ->orderBy('name')
                    ->with(['squadMemberships' => fn ($query) => $query
                        ->where('tenant_id', self::currentTenantId())
                        ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                        ->with('squad.ageClass')])
                    ->get()
                    ->mapWithKeys(function (Student $student): array {
                        $squadLabels = $student->squadMemberships
                            ->map(fn (StudentSquadMembership $membership): ?string => $membership->squad === null
                                ? null
                                : $membership->squad->name . ($membership->squad->ageClass === null
                                    ? ''
                                    : ' — ' . $membership->squad->ageClass->name))
                            ->filter()
                            ->unique()
                            ->implode(', ');

                        return [
                            $student->getKey() => $student->name . ($squadLabels !== ''
                                ? ' — ' . $squadLabels
                                : ' — Kelas belum ditentukan — Kelompok usia belum ditentukan'),
                        ];
                    })
                    ->all())
                ->searchable()
                ->preload()
                ->live()
                ->helperText(fn (Get $get): ?string => static::studentPlacementInformation($get('student_id')))
                ->required(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_INDIVIDUAL)
                ->visible(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_INDIVIDUAL),
            Select::make('age_class_id')
                ->label('Kelompok usia')
                ->options(fn (): array => AgeClass::query()
                    ->where('tenant_id', self::currentTenantId())
                    ->where('is_active', true)
                    ->orderBy('age')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_AGE_CLASS)
                ->visible(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_AGE_CLASS),
            Select::make('squad_id')
                ->label('Kelas')
                ->options(fn (): array => Squad::query()
                    ->where('tenant_id', self::currentTenantId())
                    ->where('is_active', true)
                    ->with('ageClass:id,name')
                    ->orderBy('name')
                    ->get(['id', 'name', 'age_class_id'])
                    ->mapWithKeys(fn (Squad $squad): array => [
                        $squad->getKey() => $squad->ageClass === null
                            ? $squad->name
                            : "{$squad->name} — {$squad->ageClass->name}",
                    ])
                    ->all())
                ->searchable()
                ->preload()
                ->required(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_SQUAD)
                ->visible(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_SQUAD),
            Select::make('bill_type_id')
                ->label('Jenis tagihan')
                ->helperText('Form ini menerbitkan satu tagihan sekarang. Tagihan bersiklus perlu disinkronkan dahulu dari modul Jenis Tagihan, lalu berulang sesuai jadwal.')
                ->options(fn (): array => BillType::query()
                    ->where('tenant_id', self::currentTenantId())
                    ->where('billing_cycle', 'one_time')
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required(),
            TextInput::make('title_id')->label('Judul')->required()->maxLength(200),
            DatePicker::make('due_date')->label('Jatuh tempo')->nullable(),
            Textarea::make('notes_id')->label('Catatan')->rows(3),
        ];
    }

    public static function getRelations(): array
    {
        return [RelationManagers\PaymentAttemptsRelationManager::class];
    }

    /** @return Builder<FinanceBill> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'student:id,student_code,name',
                'billType:id,name',
            ])
            ->withSum('payments', 'amount_paid')
            ->orderByDesc('finance_bills.created_at')
            ->orderByDesc('finance_bills.id');
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'paid' => 'success',
            'issued' => 'info',
            'partially_paid' => 'warning',
            'overdue' => 'danger',
            'draft', 'cancelled' => 'gray',
            default => 'gray',
        };
    }

    public static function studentPlacementInformation(?string $studentId): ?string
    {
        if (blank($studentId)) {
            return null;
        }

        $student = Student::query()
            ->where('tenant_id', static::currentTenantId())
            ->whereKey($studentId)
            ->with(['squadMemberships' => fn ($query) => $query
                ->where('tenant_id', static::currentTenantId())
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                ->with('squad.ageClass')])
            ->first();

        if ($student === null) {
            return null;
        }

        $placements = $student->squadMemberships
            ->map(fn (StudentSquadMembership $membership): ?string => $membership->squad === null
                ? null
                : $membership->squad->name . ' — Kelompok usia: ' . ($membership->squad->ageClass?->name ?? 'belum ditentukan'))
            ->filter()
            ->unique()
            ->implode(', ');

        return $placements === ''
            ? 'Kelas belum ditentukan — Kelompok usia belum ditentukan'
            : 'Kelas: ' . $placements;
    }

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return [
            'draft' => 'Draf',
            'issued' => 'Terbit',
            'partially_paid' => 'Sebagian dibayar',
            'paid' => 'Lunas',
            'overdue' => 'Jatuh tempo',
            'cancelled' => 'Dibatalkan',
        ];
    }

    public static function applyStatusFilter(Builder $query, ?string $status): Builder
    {
        if (blank($status) || ! array_key_exists($status, static::statusOptions())) {
            return $query;
        }

        if ($status !== 'overdue') {
            $query->where('finance_bills.status', $status);

            if (in_array($status, ['issued', 'partially_paid'], true)) {
                $query->where(function (Builder $notOverdueQuery): void {
                    $notOverdueQuery
                        ->whereNull('finance_bills.due_date')
                        ->orWhereDate('finance_bills.due_date', '>=', today());
                });
            }

            return $query;
        }

        return static::applyOverdueCondition(
            $query
                ->whereIn('finance_bills.status', ['issued', 'partially_paid', 'overdue'])
        );
    }

    public static function effectiveStatus(FinanceBill $bill): string
    {
        if ($bill->status === 'overdue') {
            return 'overdue';
        }

        if (in_array($bill->status, ['issued', 'partially_paid'], true)
            && $bill->due_date !== null
            && $bill->due_date->toDateString() < today()->toDateString()) {
            return 'overdue';
        }

        return $bill->status;
    }

    /** @param Builder<FinanceBill> $query */
    private static function applyOverdueCondition(Builder $query): Builder
    {
        return $query->where(function (Builder $overdueQuery): void {
            $overdueQuery
                ->where('finance_bills.status', 'overdue')
                ->orWhere(function (Builder $dateQuery): void {
                    $dateQuery
                        ->whereIn('finance_bills.status', ['issued', 'partially_paid'])
                        ->whereDate('finance_bills.due_date', '<', today());
                });
        });
    }

    /** @return array<string, string> */
    public static function periodOptions(): array
    {
        return [
            'today' => 'Hari ini',
            'week' => 'Minggu ini',
            'month' => 'Bulan ini',
            'four_months' => '4 bulan ini',
            'year' => 'Tahun ini',
            'custom' => 'Rentang tanggal',
        ];
    }

    /** @return array<string, string> */
    public static function billTypeOptions(): array
    {
        return BillType::query()
            ->where('tenant_id', static::currentTenantId())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /** @return array<string, string> */
    public static function ageClassOptions(): array
    {
        return AgeClass::query()
            ->where('tenant_id', static::currentTenantId())
            ->whereHas('squads.memberships', fn (Builder $membershipQuery): Builder => $membershipQuery
                ->where('tenant_id', static::currentTenantId())
                ->where('status', StudentSquadMembership::STATUS_ACTIVE))
            ->orderBy('age')
            ->pluck('name', 'id')
            ->all();
    }

    /** @return array<string, string> */
    public static function squadOptions(): array
    {
        return Squad::query()
            ->where('tenant_id', static::currentTenantId())
            ->whereHas('memberships', fn (Builder $membershipQuery): Builder => $membershipQuery
                ->where('tenant_id', static::currentTenantId())
                ->where('status', StudentSquadMembership::STATUS_ACTIVE))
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

    public static function periodFilter(): SelectFilter
    {
        return SelectFilter::make('period')
            ->label('Filter periode')
            ->options(static::periodOptions())
            ->default('month')
            ->selectablePlaceholder(false)
            ->query(fn (Builder $query, array $data): Builder => static::applyPeriodFilter($query, $data['value'] ?? null));
    }

    public static function statusFilter(): SelectFilter
    {
        return SelectFilter::make('status')
            ->label('Status tagihan')
            ->options(static::statusOptions())
            ->query(fn (Builder $query, array $data): Builder => static::applyStatusFilter($query, $data['value'] ?? null));
    }

    public static function billTypeFilter(): SelectFilter
    {
        return SelectFilter::make('bill_type_id')
            ->label('Jenis tagihan')
            ->options(fn (): array => static::billTypeOptions())
            ->searchable()
            ->preload()
            ->query(fn (Builder $query, array $data): Builder => static::applyBillTypeFilter($query, $data['value'] ?? null));
    }

    public static function ageClassFilter(): SelectFilter
    {
        return SelectFilter::make('age_class_id')
            ->label('Kelompok usia saat ini')
            ->options(fn (): array => static::ageClassOptions())
            ->searchable()
            ->preload()
            ->query(fn (Builder $query, array $data): Builder => static::applyAgeClassFilter($query, $data['value'] ?? null));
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

    public static function dueDateRangeFilter(): Filter
    {
        return static::dateRangeFilter('due_date_range', 'Tanggal jatuh tempo', 'due_date');
    }

    public static function issuedDateRangeFilter(): Filter
    {
        return static::dateRangeFilter('issued_date_range', 'Tanggal terbit', 'issued_at');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Builder<FinanceBill>  $query
     * @return Builder<FinanceBill>
     */
    public static function applyTableFiltersToQuery(Builder $query, array $filters): Builder
    {
        $query = static::applyPeriodFilter($query, data_get($filters, 'period.value'));
        $query = static::applyStatusFilter($query, data_get($filters, 'status.value'));
        $query = static::applyBillTypeFilter($query, data_get($filters, 'bill_type_id.value'));
        $query = static::applyAgeClassFilter($query, data_get($filters, 'age_class_id.value'));
        $query = static::applySquadFilter($query, data_get($filters, 'squad_id.value'));

        return static::applyDateRanges($query, $filters);
    }

    /**
     * @return array{from: CarbonImmutable|null, until: CarbonImmutable|null}
     */
    public static function periodUtcBounds(?string $period, ?string $dateFrom = null, ?string $dateUntil = null, ?string $timezone = null): array
    {
        $resolvedTimezone = $timezone ?? static::tenantTimezone();

        if (blank($period) || ! array_key_exists($period, static::periodOptions())) {
            return ['from' => null, 'until' => null];
        }

        if ($period === 'custom') {
            $from = static::parseLocalDate($dateFrom, $resolvedTimezone);
            $until = static::parseLocalDate($dateUntil, $resolvedTimezone);

            if ($from !== null && $until !== null && $from->greaterThan($until)) {
                [$from, $until] = [$until, $from];
            }

            return [
                'from' => $from?->startOfDay()->utc(),
                'until' => $until?->endOfDay()->utc(),
            ];
        }

        $today = CarbonImmutable::now($resolvedTimezone)->startOfDay();

        return match ($period) {
            'today' => [
                'from' => $today->startOfDay()->utc(),
                'until' => $today->endOfDay()->utc(),
            ],
            'week' => [
                'from' => $today->startOfWeek(CarbonInterface::MONDAY)->startOfDay()->utc(),
                'until' => $today->endOfWeek(CarbonInterface::SUNDAY)->endOfDay()->utc(),
            ],
            'four_months' => static::fourMonthBounds($today),
            'year' => [
                'from' => $today->startOfYear()->startOfDay()->utc(),
                'until' => $today->endOfYear()->endOfDay()->utc(),
            ],
            default => [
                'from' => $today->startOfMonth()->startOfDay()->utc(),
                'until' => $today->endOfMonth()->endOfDay()->utc(),
            ],
        };
    }

    /**
     * @param  Builder<FinanceBill>  $query
     * @return Builder<FinanceBill>
     */
    public static function applyPeriodFilter(Builder $query, ?string $period): Builder
    {
        if (blank($period) || $period === 'custom') {
            return $query;
        }

        $bounds = static::periodUtcBounds($period);

        return static::applyTimestampBounds($query, 'finance_bills.issued_at', 'finance_bills.created_at', $bounds);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array{from: CarbonImmutable|null, until: CarbonImmutable|null}  $bounds
     * @return Builder<TModel>
     */
    public static function applyTimestampBounds(Builder $query, string $primaryColumn, string $fallbackColumn, array $bounds): Builder
    {
        $from = $bounds['from'];
        $until = $bounds['until'];

        if ($from !== null) {
            $query->where(function (Builder $dateQuery) use ($primaryColumn, $fallbackColumn, $from): void {
                $dateQuery->where($primaryColumn, '>=', $from)
                    ->orWhere(fn (Builder $fallbackQuery): Builder => $fallbackQuery
                        ->whereNull($primaryColumn)
                        ->where($fallbackColumn, '>=', $from));
            });
        }

        if ($until !== null) {
            $query->where(function (Builder $dateQuery) use ($primaryColumn, $fallbackColumn, $until): void {
                $dateQuery->where($primaryColumn, '<=', $until)
                    ->orWhere(fn (Builder $fallbackQuery): Builder => $fallbackQuery
                        ->whereNull($primaryColumn)
                        ->where($fallbackColumn, '<=', $until));
            });
        }

        return $query;
    }

    public static function parseLocalDate(?string $value, string $timezone): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse((string) $value, $timezone);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{from: CarbonImmutable, until: CarbonImmutable} */
    private static function fourMonthBounds(CarbonImmutable $today): array
    {
        $periodIndex = intdiv($today->month - 1, 4);
        $startMonth = ($periodIndex * 4) + 1;
        $start = $today->setMonth($startMonth)->startOfMonth();
        $end = $start->addMonthsNoOverflow(3)->endOfMonth();

        return [
            'from' => $start->startOfDay()->utc(),
            'until' => $end->endOfDay()->utc(),
        ];
    }

    public static function applyBillTypeFilter(Builder $query, ?string $billTypeId): Builder
    {
        if (blank($billTypeId)) {
            return $query;
        }

        return $query->whereHas('billType', fn (Builder $billTypeQuery): Builder => $billTypeQuery
            ->where('tenant_id', static::currentTenantId())
            ->whereKey($billTypeId));
    }

    public static function applyAgeClassFilter(Builder $query, ?string $ageClassId): Builder
    {
        if (blank($ageClassId)) {
            return $query;
        }

        return $query->whereHas('student.squadMemberships', fn (Builder $membershipQuery): Builder => $membershipQuery
            ->where('tenant_id', static::currentTenantId())
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery
                ->where('tenant_id', static::currentTenantId())
                ->where('age_class_id', $ageClassId)));
    }

    public static function applySquadFilter(Builder $query, ?string $squadId): Builder
    {
        if (blank($squadId)) {
            return $query;
        }

        return $query->whereHas('student.squadMemberships', fn (Builder $membershipQuery): Builder => $membershipQuery
            ->where('tenant_id', static::currentTenantId())
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->where('squad_id', $squadId)
            ->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery
                ->where('tenant_id', static::currentTenantId())));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    private static function dateRangeFilter(string $name, string $label, string $column): Filter
    {
        return Filter::make($name)
            ->label($label)
            ->schema([
                DatePicker::make('date_from')->label('Dari tanggal'),
                DatePicker::make('date_until')->label('Sampai tanggal')->afterOrEqual('date_from'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRange($query, $column, $data))
            ->indicateUsing(function (array $data) use ($label): array {
                $from = $data['date_from'] ?? null;
                $until = $data['date_until'] ?? null;

                if (blank($from) && blank($until)) {
                    return [];
                }

                return ["{$label}: " . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
            });
    }

    /** @param array<string, mixed> $data */
    private static function applyDateRange(Builder $query, string $column, array $data): Builder
    {
        $from = $data['date_from'] ?? null;
        $until = $data['date_until'] ?? null;

        if ($column === 'issued_at') {
            $bounds = static::periodUtcBounds('custom', is_string($from) ? $from : null, is_string($until) ? $until : null);

            return static::applyTimestampBounds($query, 'finance_bills.issued_at', 'finance_bills.created_at', $bounds);
        }

        if (filled($from) && filled($until) && (string) $from > (string) $until) {
            [$from, $until] = [$until, $from];
        }

        return $query
            ->when(filled($from), fn (Builder $dateQuery): Builder => $dateQuery->whereDate($column, '>=', $from))
            ->when(filled($until), fn (Builder $dateQuery): Builder => $dateQuery->whereDate($column, '<=', $until));
    }

    /** @param array<string, mixed> $filters */
    private static function applyDateRanges(Builder $query, array $filters): Builder
    {
        $query = static::applyDateRange($query, 'due_date', data_get($filters, 'due_date_range', []));

        return static::applyDateRange($query, 'issued_at', data_get($filters, 'issued_date_range', []));
    }

    private static function canCancel(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('finance_bill.cancel'));
    }

    private static function currentTenantId(): ?string
    {
        $user = auth()->user();

        return $user instanceof User ? $user->tenant_id : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageFinanceBills::route('/'),
            'view' => Pages\ViewFinanceBill::route('/{record}'),
        ];
    }
}
