<?php

namespace App\Filament\App\Resources\BillTypes;

use App\Filament\App\Resources\TenantResource;
use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\Squad;
use App\Models\Student;
use App\Services\NameCodeGenerator;
use App\Services\RecurringFinanceBillIssuer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use UnitEnum;

class BillTypeResource extends TenantResource
{
    protected static ?string $model = BillType::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Jenis Tagihan';

    protected static ?string $modelLabel = 'Jenis Tagihan';

    protected static ?string $pluralModelLabel = 'Jenis Tagihan';

    protected static ?string $deletePermission = 'bill_type.manage';

    protected static string $viewPermission = 'bill_type.view';

    protected static ?string $createPermission = 'bill_type.manage';

    protected static ?string $updatePermission = 'bill_type.manage';

    protected static array $formFields = ['name' => 'text', 'code' => 'text', 'default_amount' => 'number', 'billing_cycle' => 'text', 'cycle_mode' => 'text', 'recipient_type' => 'text', 'recipient_ids' => 'text', 'due_day' => 'number', 'due_date_mode' => 'text', 'description' => 'textarea', 'is_active' => 'boolean'];

    protected static array $tableFields = ['code' => 'text', 'name' => 'text', 'default_amount' => 'text', 'billing_cycle' => 'badge', 'is_active' => 'badge'];

    protected static array $filters = [];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            TextInput::make('name')
                ->label('Nama jenis tagihan')
                ->required()
                ->maxLength(150)
                ->live(onBlur: true)
                ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                    if (blank($get('code'))) {
                        $set('code', static::generateCode($state));
                    }
                }),
            TextInput::make('code')
                ->label('Kode tagihan')
                ->placeholder('Contoh: iuran_bulanan_661234')
                ->helperText('Kode otomatis dari nama, 2 digit kode Akademi, dan 4 digit acak. Kode tersimpan tidak berubah.')
                ->readOnly()
                ->required()
                ->alphaDash()
                ->maxLength(100)
                ->scopedUnique(
                    BillType::class,
                    'code',
                    ignoreRecord: true,
                    modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                )
                ->validationMessages(['unique' => 'Kode jenis tagihan sudah digunakan.']),
            TextInput::make('default_amount')
                ->label('Nominal default')
                ->prefix('Rp')
                ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
                ->stripCharacters('.')
                ->formatStateUsing(function (mixed $state, ?BillType $record): mixed {
                    $rawAmount = $record?->getRawOriginal('default_amount') ?? $record?->default_amount ?? $state;

                    if (! filled($rawAmount)) {
                        return $state;
                    }

                    $amount = (string) $rawAmount;

                    if (! is_numeric($amount)) {
                        $amount = str_replace('.', '', $amount);
                    }

                    return is_numeric($amount)
                        ? (string) (int) round((float) $amount)
                        : $state;
                })
                ->dehydrateStateUsing(fn (mixed $state): mixed => is_string($state) ? str_replace('.', '', $state) : $state)
                ->numeric()
                ->minValue(0)
                ->required(),
            Select::make('billing_cycle')
                ->label('Siklus tagihan')
                ->options(fn (?BillType $record): array => static::billingCycleOptions($record))
                ->live()
                ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                    $maximumDueDay = $state === 'weekly' ? 7 : 28;

                    if ((int) $get('due_day') > $maximumDueDay) {
                        $set('due_day', $state === 'weekly' ? 5 : 10);
                    }
                })
                ->required()
                ->helperText(fn (Get $get): ?string => $get('billing_cycle') === 'one_time'
                    ? null
                    : 'Maksimal dua jenis tagihan siklus per tenant. Tagihan dibuat otomatis untuk siswa yang masuk cakupan.'),
            ToggleButtons::make('cycle_mode')
                ->label('Jadwal siklus')
                ->options([
                    BillType::CYCLE_MODE_CALENDAR => 'Kalender bersama',
                    BillType::CYCLE_MODE_JOIN_DATE => 'Berdasarkan tanggal masuk siswa',
                ])
                ->colors(fn (Get $get): array => [
                    BillType::CYCLE_MODE_CALENDAR => $get('cycle_mode') === BillType::CYCLE_MODE_CALENDAR ? 'primary' : 'gray',
                    BillType::CYCLE_MODE_JOIN_DATE => $get('cycle_mode') === BillType::CYCLE_MODE_JOIN_DATE ? 'primary' : 'gray',
                ])
                ->default(BillType::CYCLE_MODE_CALENDAR)
                ->inline()
                ->live()
                ->required()
                ->visible(fn (Get $get): bool => $get('billing_cycle') !== 'one_time')
                ->helperText(fn (Get $get): string => $get('cycle_mode') === BillType::CYCLE_MODE_JOIN_DATE
                    ? static::joinDateScheduleHelperText($get('billing_cycle'))
                    : 'Semua siswa dalam cakupan memakai jadwal yang sama. Contoh: jika jatuh tempo tanggal 10, setiap siswa jatuh tempo pada tanggal 10 sesuai siklusnya.'),
            Select::make('recipient_type')
                ->label('Cakupan siswa')
                ->options([
                    'all' => 'Semua siswa aktif',
                    'age_class' => 'Kelompok usia',
                    'squad' => 'Tim',
                    'student' => 'Siswa tertentu',
                ])
                ->default('all')
                ->live()
                ->afterStateUpdated(function (Set $set): void {
                    $set('recipient_ids', []);
                })
                ->required()
                ->visible(fn (Get $get): bool => $get('billing_cycle') !== 'one_time'),
            Select::make('recipient_ids')
                ->label(fn (Get $get): string => match ($get('recipient_type')) {
                    'age_class' => 'Pilih kelompok usia',
                    'squad' => 'Pilih tim',
                    'student' => 'Pilih siswa',
                    default => 'Penerima',
                })
                ->multiple()
                ->searchable()
                ->preload()
                ->options(fn (Get $get): array => static::recipientOptions($get('recipient_type')))
                ->required(fn (Get $get): bool => $get('billing_cycle') !== 'one_time' && $get('recipient_type') !== 'all')
                ->visible(fn (Get $get): bool => $get('billing_cycle') !== 'one_time' && $get('recipient_type') !== 'all'),
            ToggleButtons::make('due_date_mode')
                ->label('Aturan tanggal jatuh tempo')
                ->options([
                    BillType::DUE_DATE_MODE_PERIOD_END => 'Akhir siklus (otomatis)',
                    BillType::DUE_DATE_MODE_FIXED => 'Tanggal tertentu',
                ])
                ->colors(fn (Get $get): array => [
                    BillType::DUE_DATE_MODE_PERIOD_END => $get('due_date_mode') === BillType::DUE_DATE_MODE_PERIOD_END ? 'primary' : 'gray',
                    BillType::DUE_DATE_MODE_FIXED => $get('due_date_mode') === BillType::DUE_DATE_MODE_FIXED ? 'primary' : 'gray',
                ])
                ->default(BillType::DUE_DATE_MODE_PERIOD_END)
                ->inline()
                ->live()
                ->required()
                ->visible(fn (Get $get): bool => $get('billing_cycle') !== 'one_time' && $get('cycle_mode') === BillType::CYCLE_MODE_CALENDAR)
                ->helperText(fn (Get $get): string => $get('due_date_mode') === BillType::DUE_DATE_MODE_FIXED
                    ? 'Tentukan tanggal atau hari jatuh tempo sendiri.'
                    : static::periodEndScheduleHelperText($get('billing_cycle'))),
            TextInput::make('due_day')
                ->label(fn (Get $get): string => $get('billing_cycle') === 'weekly' ? 'Hari jatuh tempo' : 'Tanggal jatuh tempo')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(fn (Get $get): int => $get('billing_cycle') === 'weekly' ? 7 : 28)
                ->default(fn (Get $get): int => $get('billing_cycle') === 'weekly' ? 5 : 10)
                ->required(fn (Get $get): bool => $get('due_date_mode') === BillType::DUE_DATE_MODE_FIXED)
                ->helperText(fn (Get $get): string => static::calendarScheduleHelperText($get('billing_cycle')))
                ->visible(fn (Get $get): bool => $get('billing_cycle') !== 'one_time'
                    && $get('cycle_mode') === BillType::CYCLE_MODE_CALENDAR
                    && $get('due_date_mode') === BillType::DUE_DATE_MODE_FIXED),
            Textarea::make('description')
                ->label('Deskripsi')
                ->rows(3),
            Toggle::make('is_active')
                ->label('Status aktif')
                ->default(true),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('code')->label('Kode')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('name')->label('Nama jenis tagihan')->searchable()->sortable(),
            TextColumn::make('default_amount')
                ->label('Nominal default')
                ->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.')),
            TextColumn::make('billing_cycle')
                ->label('Siklus tagihan')
                ->formatStateUsing(fn (string $state): string => static::billingCycleLabels()[$state] ?? $state)
                ->badge(),
            TextColumn::make('cycle_mode')
                ->label('Jadwal')
                ->formatStateUsing(fn (?string $state): string => $state === BillType::CYCLE_MODE_JOIN_DATE ? 'Tanggal masuk siswa' : 'Kalender bersama')
                ->badge(),
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge()
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
        ])
            ->filters([
                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options(['1' => 'Aktif', '0' => 'Tidak aktif']),
                SelectFilter::make('billing_cycle')
                    ->label('Siklus tagihan')
                    ->options(static::billingCycleLabels()),
            ])
            ->filtersLayout(FiltersLayout::Modal)
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->filtersFormWidth(Width::Large)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withCount(['billingRules', 'studentFeeOverrides', 'financeBills', 'scholarships'])
                ->orderBy('name')
                ->orderBy('id'))
            ->recordActions([
                Action::make('syncRecurringBills')
                    ->label('Sinkronkan siswa')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->requiresConfirmation()
                    ->modalWidth(Width::FiveExtraLarge)
                    ->modalHeading('Sinkronkan tagihan siklus')
                    ->modalDescription('Pilih siswa yang dilewati pada sinkronisasi ini.')
                    ->modalSubmitActionLabel('Sinkronkan siswa')
                    ->schema(fn (BillType $record): array => [
                        ViewField::make('excluded_student_ids')
                            ->hiddenLabel()
                            ->view('filament.forms.components.recurring-bill-sync-students', fn (): array => [
                                'students' => app(RecurringFinanceBillIssuer::class)->previewBillTypeSync($record),
                            ])
                            ->default([]),
                    ])
                    ->action(function (BillType $record, array $data): void {
                        $createdCount = app(RecurringFinanceBillIssuer::class)->syncBillType(
                            $record,
                            is_array($data['excluded_student_ids'] ?? null) ? $data['excluded_student_ids'] : [],
                        );

                        Notification::make()
                            ->success()
                            ->title('Sinkronisasi selesai')
                            ->body("{$createdCount} tagihan baru dibuat.")
                            ->send();
                    })
                    ->visible(fn (BillType $record): bool => $record->billing_cycle !== 'one_time'
                        && $record->is_active
                        && static::canEdit($record)),
                EditAction::make()
                    ->mutateRecordDataUsing(function (array $data, BillType $record): array {
                        $data['default_amount'] = filled($record->default_amount)
                            ? (string) (int) round((float) $record->default_amount)
                            : null;

                        return $data;
                    })
                    ->visible(fn (BillType $record): bool => static::canEdit($record)),
                DeleteAction::make()
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip(fn (BillType $record): string => $record->hasRelatedRecords()
                        ? $record->deletionRestrictionMessage()
                        : 'Hapus jenis tagihan')
                    ->visible(fn (BillType $record): bool => static::canManageDelete($record))
                    ->disabled(fn (BillType $record): bool => ! static::canDelete($record))
                    ->before(function (BillType $record, DeleteAction $action): void {
                        if (static::canDelete($record)) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Jenis tagihan tidak dapat dihapus')
                            ->body($record->deletionRestrictionMessage())
                            ->send();

                        $action->halt();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deleteBillTypes')
                        ->label('Hapus jenis tagihan terpilih')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            abort_unless(static::allows('bill_type.manage'), 403);

                            $totalRecords = $records
                                ->filter(fn (mixed $record): bool => $record instanceof BillType)
                                ->count();
                            $deletableRecords = $records->filter(
                                fn (mixed $record): bool => $record instanceof BillType && static::canDelete($record),
                            );
                            $blockedRecords = $deletableRecords->filter(
                                fn (BillType $record): bool => $record->hasRelatedRecords(),
                            );
                            $deletedRecords = $deletableRecords->reject(
                                fn (BillType $record): bool => $record->hasRelatedRecords(),
                            );

                            $deletedRecords->each(fn (BillType $record): mixed => $record->delete());

                            $deletedCount = $deletedRecords->count();
                            $blockedCount = $blockedRecords->count();
                            $notification = Notification::make()
                                ->title("Menghapus {$deletedCount} dari {$totalRecords} jenis tagihan")
                                ->body($blockedCount > 0 ? "{$blockedCount} jenis tagihan tidak dapat dihapus." : null);

                            if ($deletedCount > 0) {
                                $notification->success()->send();

                                return;
                            }

                            $notification->warning()->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::allows('bill_type.manage')),
                ]),
            ]);
    }

    /** @return array<string, string> */
    public static function billingCycleLabels(): array
    {
        return [
            'one_time' => 'Sekali (non-siklus)',
            'weekly' => 'Mingguan',
            'monthly' => 'Bulanan',
            'quarterly' => 'Per 3 bulan',
            'four_monthly' => 'Setiap 4 bulan',
            'yearly' => 'Tahunan',
        ];
    }

    public static function calendarScheduleHelperText(?string $billingCycle): string
    {
        return match ($billingCycle) {
            'weekly' => 'Pilih hari: 1 = Senin, 2 = Selasa, 3 = Rabu, 4 = Kamis, 5 = Jumat, 6 = Sabtu, 7 = Minggu. Contoh 5 berarti jatuh tempo setiap Jumat.',
            'monthly' => 'Tanggal ini berlaku setiap bulan. Contoh 10 berarti jatuh tempo tanggal 10 setiap bulan.',
            'quarterly' => 'Tanggal ini berlaku di bulan terakhir tiap 3 bulan. Contoh 10: 10 Maret, 10 Juni, 10 September, dan 10 Desember.',
            'four_monthly' => 'Tanggal ini berlaku di bulan terakhir tiap 4 bulan. Contoh 10: 10 April, 10 Agustus, dan 10 Desember.',
            'yearly' => 'Tanggal ini berlaku setiap Desember. Contoh 10 berarti jatuh tempo 10 Desember setiap tahun.',
            default => 'Tanggal jatuh tempo mengikuti siklus tagihan yang dipilih.',
        };
    }

    public static function periodEndScheduleHelperText(?string $billingCycle): string
    {
        return match ($billingCycle) {
            'weekly' => 'Jatuh tempo otomatis pada hari terakhir setiap pekan, yaitu Minggu.',
            'monthly' => 'Jatuh tempo otomatis pada hari terakhir setiap bulan: 28, 29, 30, atau 31 sesuai kalender.',
            'quarterly' => 'Jatuh tempo otomatis pada hari terakhir bulan terakhir tiap 3 bulan: Maret, Juni, September, dan Desember.',
            'four_monthly' => 'Jatuh tempo otomatis pada hari terakhir bulan terakhir tiap 4 bulan: April, Agustus, dan Desember.',
            'yearly' => 'Jatuh tempo otomatis pada 31 Desember setiap tahun.',
            default => 'Jatuh tempo otomatis pada hari terakhir periode siklus.',
        };
    }

    public static function joinDateScheduleHelperText(?string $billingCycle): string
    {
        return match ($billingCycle) {
            'weekly' => 'Jatuh tempo dihitung setiap 7 hari dari tanggal masuk siswa. Contoh: masuk 5 Januari, jatuh tempo 5, 12, 19 Januari, dan seterusnya.',
            'monthly' => 'Jatuh tempo mengikuti tanggal masuk setiap bulan. Contoh: masuk 15 Januari, jatuh tempo setiap tanggal 15. Jika masuk tanggal 29–31, bulan yang lebih pendek memakai hari terakhirnya; masuk 31 Januari berarti jatuh tempo 28 Februari (29 saat tahun kabisat), lalu 31 Maret.',
            'quarterly' => 'Jatuh tempo setiap 3 bulan dari tanggal masuk. Contoh: masuk 15 Januari, jatuh tempo 15 April, 15 Juli, dan seterusnya. Jika tanggal tersebut tidak tersedia, otomatis memakai hari terakhir bulan itu; masuk 31 Januari berarti jatuh tempo 30 April, lalu 31 Juli.',
            'four_monthly' => 'Jatuh tempo setiap 4 bulan dari tanggal masuk. Contoh: masuk 15 Januari, jatuh tempo 15 Mei, 15 September, dan seterusnya. Jika tanggal tersebut tidak tersedia, otomatis memakai hari terakhir bulan itu; masuk 31 Januari berarti jatuh tempo 31 Mei, lalu 30 September.',
            'yearly' => 'Jatuh tempo setiap tahun pada tanggal masuk. Contoh: masuk 15 Januari, jatuh tempo setiap 15 Januari. Jika masuk 29 Februari, tahun yang bukan kabisat memakai 28 Februari.',
            default => 'Jatuh tempo dihitung otomatis dari tanggal masuk siswa.',
        };
    }

    /** @return array<string, string> */
    public static function billingCycleOptions(?BillType $record = null): array
    {
        $options = static::billingCycleLabels();
        $recurringCount = BillType::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->whereIn('recurring_slot', ['cycle_1', 'cycle_2'])
            ->when($record !== null, fn (Builder $query): Builder => $query->whereKeyNot($record->getKey()))
            ->count();

        if ($recurringCount >= 2) {
            return array_intersect_key($options, ['one_time' => true]);
        }

        return $options;
    }

    /** @return array<string, string> */
    public static function recipientOptions(mixed $recipientType): array
    {
        $tenantId = auth()->user()?->tenant_id;

        return match ($recipientType) {
            'age_class' => AgeClass::query()->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('age')->pluck('name', 'id')->all(),
            'squad' => Squad::query()->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'student' => Student::query()->where('tenant_id', $tenantId)->where('registration_status', 'accepted')->where('player_status', 'active')->orderBy('name')->pluck('name', 'id')->all(),
            default => [],
        };
    }

    public static function generateCode(?string $name): string
    {
        return app(NameCodeGenerator::class)->generate(
            BillType::class,
            $name,
            auth()->user()?->tenant_id,
            'code',
            100,
        );
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof BillType
            && static::canManageDelete($record)
            && ! $record->hasRelatedRecords();
    }

    public static function canManageDelete(Model $record): bool
    {
        return $record instanceof BillType && parent::canDelete($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageBillTypes::route('/'),
        ];
    }
}
