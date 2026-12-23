<?php

namespace App\Filament\Platform\Pages;

use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use App\Models\PaymentFeePolicy;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Services\DeploymentModePolicy;
use App\Services\PaymentFeeCalculator;
use App\Services\PaymentFeePolicyResolver;
use App\Services\PaymentFeePolicyService;
use App\Services\PaymentFeeSimulator;
use App\Services\SsbWithdrawalService;
use App\Support\BasisPointFormatter;
use App\Support\PaymentFeeFormState;
use App\Support\QueryMemo;
use App\Support\RupiahFormatter;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class PaymentFeeConfiguration extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string | UnitEnum | null $navigationGroup = 'Pengaturan Pembayaran';

    protected static ?string $navigationLabel = 'Konfigurasi Biaya Pembayaran dan Penarikan';

    protected static ?string $title = 'Konfigurasi Biaya Pembayaran dan Penarikan';

    protected static ?string $slug = 'payment-fee-policies';

    protected static ?int $navigationSort = 3;

    public const int MAX_WITHDRAWAL_AMOUNT = 1_000_000_000;

    public const string AUTO_INHERIT = 'inherit';

    public const string AUTO_ON = 'on';

    public const string AUTO_OFF = 'off';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill($this->currentState());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (): HtmlString => new HtmlString(view('filament.platform.payment-fee-summary-cards', [
                'distribution' => app(PaymentFeePolicyService::class)->studentBillBurdenDistribution(),
            ])->render())),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Simpan Konfigurasi Global')
                            ->icon(Heroicon::OutlinedCheck)
                            ->submit('save')
                            ->keyBindings(['mod+s']),
                    ])->alignEnd(),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->schema([
                        Group::make([
                            Section::make('Tagihan siswa (siswa → SSB)')
                                ->description('Pembayaran QRIS tagihan siswa. Dana bersih masuk ke dompet SSB.')
                                ->icon(Heroicon::OutlinedAcademicCap)
                                ->schema([
                                    Group::make(static::flowFields(PaymentFeePurpose::StudentBill))->statePath('student_bill'),
                                ]),
                            Section::make('Kompetisi (SSB → LTS)')
                                ->description('Pembayaran QRIS biaya pendaftaran kompetisi. Dana langsung masuk ke LTS.')
                                ->icon(Heroicon::OutlinedTrophy)
                                ->schema([
                                    Group::make(static::flowFields(PaymentFeePurpose::Competition))->statePath('competition'),
                                ]),
                            Section::make('Langganan SSB (SSB → Platform)')
                                ->description('Pembayaran QRIS invoice langganan. Hanya MDR yang berlaku, tanpa biaya platform tambahan. Tagihan yang belum dibayar ikut dihitung ulang saat disimpan.')
                                ->icon(Heroicon::OutlinedCube)
                                ->visible(fn (): bool => static::managesSubscriptionFees())
                                ->schema([
                                    Group::make(static::flowFields(PaymentFeePurpose::Subscription))->statePath('subscription'),
                                ]),
                            Section::make('Penarikan dana SSB')
                                ->description('Berlaku untuk penarikan saldo dompet SSB ke rekening pencairan.')
                                ->icon(Heroicon::OutlinedBanknotes)
                                ->schema([
                                    Group::make([
                                        ...static::withdrawalFields(required: true, global: true),
                                        ...static::globalAutoWithdrawalFields(),
                                    ])->statePath('withdrawal'),
                                ]),
                        ])->columnSpan(['xl' => 2]),
                        Group::make([
                            Tabs::make('simulation')->tabs([
                                Tab::make('Simulasi tagihan')->schema([
                                    ...static::simulationInputs('sim_student_bill', 'Contoh nominal tagihan'),
                                    Html::make(fn (Get $get): HtmlString => app(PaymentFeeSimulator::class)
                                        ->simulate(PaymentFeePurpose::StudentBill, $get('student_bill'), $get('sim_student_bill'))),
                                ]),
                                Tab::make('Simulasi kompetisi')->schema([
                                    ...static::simulationInputs('sim_competition', 'Contoh biaya pendaftaran'),
                                    Html::make(fn (Get $get): HtmlString => app(PaymentFeeSimulator::class)
                                        ->simulate(PaymentFeePurpose::Competition, $get('competition'), $get('sim_competition'))),
                                ]),
                                Tab::make('Simulasi langganan')
                                    ->visible(fn (): bool => static::managesSubscriptionFees())
                                    ->schema([
                                        ...static::simulationInputs('sim_subscription', 'Contoh harga langganan'),
                                        Html::make(fn (Get $get): HtmlString => app(PaymentFeeSimulator::class)
                                            ->simulate(PaymentFeePurpose::Subscription, $get('subscription'), $get('sim_subscription'))),
                                    ]),
                            ]),
                        ])->columnSpan(['xl' => 1]),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Tenant::query()->where('status', 'active')->with('studentBillFeePolicy'))
            ->heading('Pengaturan per SSB')
            ->description('Semua SSB memakai konfigurasi global, kecuali yang diberi pengaturan khusus.')
            ->columns([
                TextColumn::make('name')
                    ->label('SSB')
                    ->description(fn (Tenant $record): ?string => $record->slug)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('platform_fee')
                    ->label('Biaya platform')
                    ->state(function (Tenant $record): string {
                        $policy = $this->effectivePolicy($record);

                        return $policy->platform_fee_mode === PlatformFeeMode::Fixed
                            ? RupiahFormatter::format($policy->platform_fee_fixed_amount)
                            : BasisPointFormatter::format($policy->platform_fee_basis_points) . ' dari pokok';
                    }),
                TextColumn::make('mdr')
                    ->label('MDR QRIS')
                    ->state(fn (Tenant $record): string => BasisPointFormatter::format($this->effectivePolicy($record)->estimated_mdr_basis_points)),
                TextColumn::make('burden')
                    ->label('Biaya ditanggung')
                    ->state(fn (Tenant $record): string => $this->burdenLabel($this->effectivePolicy($record))),
                TextColumn::make('minimum_withdrawal')
                    ->label('Minimum penarikan')
                    ->state(fn (Tenant $record): string => RupiahFormatter::format(app(SsbWithdrawalService::class)->minimumAmount((string) $record->getKey()))),
                TextColumn::make('reserve')
                    ->label('Saldo mengendap')
                    ->state(fn (Tenant $record): string => RupiahFormatter::format(app(SsbWithdrawalService::class)->reserveAmount((string) $record->getKey()))),
                TextColumn::make('auto_withdrawal')
                    ->label('Penarikan otomatis')
                    ->badge()
                    ->state(fn (Tenant $record): string => app(SsbWithdrawalService::class)->autoWithdrawalEnabled($record)
                        ? 'Aktif, tiap ' . app(SsbWithdrawalService::class)->autoWithdrawalIntervalDays($record) . ' hari'
                        : 'Nonaktif')
                    ->color(fn (string $state): string => $state === 'Nonaktif' ? 'gray' : 'success'),
                TextColumn::make('source')
                    ->label('Sumber')
                    ->badge()
                    ->state(fn (Tenant $record): string => static::hasCustomSettings($record) ? 'Khusus' : 'Global')
                    ->color(fn (string $state): string => $state === 'Khusus' ? 'warning' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->label('Sumber')
                    ->options(['global' => 'Global', 'custom' => 'Khusus'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'custom' => $query->where(fn (Builder $query): Builder => $query
                            ->whereHas('studentBillFeePolicy')
                            ->orWhereNotNull('min_withdrawal_amount')
                            ->orWhereNotNull('reserve_amount')
                            ->orWhereNotNull('auto_withdrawal_enabled')
                            ->orWhereNotNull('auto_withdrawal_interval_days')),
                        'global' => $query->whereDoesntHave('studentBillFeePolicy')
                            ->whereNull('min_withdrawal_amount')
                            ->whereNull('reserve_amount')
                            ->whereNull('auto_withdrawal_enabled')
                            ->whereNull('auto_withdrawal_interval_days'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('customize')
                    ->label(fn (Tenant $record): string => static::hasCustomSettings($record) ? 'Ubah' : 'Atur khusus')
                    ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                    ->modalHeading(fn (Tenant $record): string => 'Konfigurasi khusus: ' . $record->name)
                    ->modalDescription('Menggantikan konfigurasi global hanya untuk SSB ini.')
                    ->modalWidth('5xl')
                    ->fillForm(fn (Tenant $record): array => [
                        ...PaymentFeeFormState::fromPolicy($this->effectivePolicy($record)),
                        'custom_fee' => $record->studentBillFeePolicy instanceof PaymentFeePolicy,
                        'simulation_amount' => PaymentFeePurpose::StudentBill->sampleAmount(),
                        'min_withdrawal_amount' => $record->min_withdrawal_amount,
                        'reserve_amount' => $record->reserve_amount,
                        'auto_withdrawal_mode' => match ($record->auto_withdrawal_enabled) {
                            true => self::AUTO_ON,
                            false => self::AUTO_OFF,
                            default => self::AUTO_INHERIT,
                        },
                        'auto_withdrawal_interval_days' => $record->auto_withdrawal_interval_days,
                    ])
                    ->schema([
                        Section::make('Biaya pembayaran tagihan siswa')
                            ->schema([
                                Toggle::make('custom_fee')
                                    ->label('Atur biaya pembayaran khusus untuk SSB ini')
                                    ->helperText('Nonaktif berarti SSB memakai kebijakan biaya global.')
                                    ->live()
                                    ->dehydrated(),
                                Grid::make(['default' => 1, 'lg' => 5])
                                    ->visible(fn (Get $get): bool => (bool) $get('custom_fee'))
                                    ->schema([
                                        Group::make(static::flowFields(PaymentFeePurpose::StudentBill))->columnSpan(['lg' => 3]),
                                        Group::make([
                                            ...static::simulationInputs('simulation_amount', 'Contoh nominal tagihan'),
                                            Html::make(fn (Get $get): HtmlString => app(PaymentFeeSimulator::class)->simulate(
                                                PaymentFeePurpose::StudentBill,
                                                [
                                                    'platform_fee_mode' => $get('platform_fee_mode'),
                                                    'platform_fee_fixed_amount' => $get('platform_fee_fixed_amount'),
                                                    'platform_fee_percent' => $get('platform_fee_percent'),
                                                    'mdr_percent' => $get('mdr_percent'),
                                                    'payer_percent' => $get('payer_percent'),
                                                ],
                                                $get('simulation_amount'),
                                            )),
                                        ])->columnSpan(['lg' => 2]),
                                    ]),
                            ]),
                        Section::make('Penarikan dana')
                            ->description('Kosongkan kolom untuk tetap memakai nilai global.')
                            ->schema([
                                ...static::withdrawalFields(required: false, global: false),
                                ...static::tenantAutoWithdrawalFields(),
                            ]),
                    ])
                    ->action(function (Tenant $record, array $data, Action $action): void {
                        $saved = $this->guarded(function (PlatformUser $actor) use ($record, $data): void {
                            DB::transaction(function () use ($record, $data, $actor): void {
                                $service = app(PaymentFeePolicyService::class);
                                $override = $record->studentBillFeePolicy;

                                if (! ($data['custom_fee'] ?? false)) {
                                    if ($override instanceof PaymentFeePolicy) {
                                        $service->deleteTenantOverride($override);
                                    }
                                } else {
                                    $policyData = PaymentFeeFormState::toPolicyData($data);

                                    if ($override instanceof PaymentFeePolicy) {
                                        $service->update($override, $policyData, $actor);
                                    } else {
                                        $service->createTenantOverride((string) $record->getKey(), $policyData, $actor);
                                    }
                                }

                                app(SsbWithdrawalService::class)->updateTenantRules(
                                    $record,
                                    filled($data['min_withdrawal_amount'] ?? null) ? (int) $data['min_withdrawal_amount'] : null,
                                    filled($data['reserve_amount'] ?? null) ? (int) $data['reserve_amount'] : null,
                                );

                                $mode = $data['auto_withdrawal_mode'] ?? self::AUTO_INHERIT;

                                app(SsbWithdrawalService::class)->updateTenantAutoRules(
                                    $record,
                                    $mode === self::AUTO_INHERIT ? null : $mode === self::AUTO_ON,
                                    $mode === self::AUTO_ON && filled($data['auto_withdrawal_interval_days'] ?? null) ? (int) $data['auto_withdrawal_interval_days'] : null,
                                );
                            });
                        });

                        if (! $saved) {
                            $action->halt();

                            return;
                        }

                        Notification::make()->success()->title('Konfigurasi khusus ' . $record->name . ' disimpan')->send();
                    }),
                Action::make('resetToGlobal')
                    ->label('Kembalikan ke global')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Tenant $record): string => 'Kembalikan ' . $record->name . ' ke konfigurasi global?')
                    ->modalDescription('Biaya pembayaran, minimum penarikan, saldo mengendap, dan penarikan otomatis khusus SSB ini dihapus dan transaksi berikutnya memakai konfigurasi global. Transaksi yang sudah berjalan tidak berubah.')
                    ->visible(fn (Tenant $record): bool => static::hasCustomSettings($record))
                    ->action(function (Tenant $record): void {
                        DB::transaction(function () use ($record): void {
                            $override = $record->studentBillFeePolicy;

                            if ($override instanceof PaymentFeePolicy) {
                                app(PaymentFeePolicyService::class)->deleteTenantOverride($override);
                            }

                            app(SsbWithdrawalService::class)->updateTenantRules($record, null, null);
                            app(SsbWithdrawalService::class)->updateTenantAutoRules($record, null, null);
                        });

                        Notification::make()->success()->title($record->name . ' kembali memakai konfigurasi global')->send();
                    }),
            ])
            ->defaultSort('name')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Belum ada SSB aktif');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        $saved = $this->guarded(function (PlatformUser $actor) use ($state): void {
            DB::transaction(function () use ($state, $actor): void {
                $service = app(PaymentFeePolicyService::class);

                $service->updateGlobal(PaymentFeePurpose::StudentBill, PaymentFeeFormState::toPolicyData($state['student_bill'] ?? []), $actor);
                $service->updateGlobal(PaymentFeePurpose::Competition, PaymentFeeFormState::toPolicyData($state['competition'] ?? []), $actor);

                if (static::managesSubscriptionFees()) {
                    $service->updateGlobal(PaymentFeePurpose::Subscription, PaymentFeeFormState::toPolicyData($state['subscription'] ?? []), $actor);
                }

                app(SsbWithdrawalService::class)->updateGlobalRules(
                    (int) ($state['withdrawal']['min_withdrawal_amount'] ?? SsbWithdrawalService::DEFAULT_MINIMUM_AMOUNT),
                    (int) ($state['withdrawal']['reserve_amount'] ?? SsbWithdrawalService::DEFAULT_RESERVE_AMOUNT),
                );
                app(SsbWithdrawalService::class)->updateGlobalAutoRules(
                    (bool) ($state['withdrawal']['auto_withdrawal_enabled'] ?? false),
                    (int) ($state['withdrawal']['auto_withdrawal_interval_days'] ?? SsbWithdrawalService::DEFAULT_AUTO_INTERVAL_DAYS),
                    (string) ($state['withdrawal']['auto_withdrawal_time'] ?? SsbWithdrawalService::DEFAULT_AUTO_TIME),
                );
            });
        });

        if ($saved) {
            Notification::make()->success()->title('Konfigurasi global disimpan')->send();
        }
    }

    /**
     * @return array<int, Fieldset|Text>
     */
    public static function flowFields(PaymentFeePurpose $purpose): array
    {
        return [
            Fieldset::make('Biaya platform')
                ->visible($purpose !== PaymentFeePurpose::Subscription)
                ->columns(2)
                ->schema([
                    Select::make('platform_fee_mode')
                        ->label('Jenis biaya')
                        ->options(PlatformFeeMode::class)
                        ->default(PlatformFeeMode::Fixed->value)
                        ->selectablePlaceholder(false)
                        ->helperText('Nominal tetap per transaksi, atau persentase dari nominal pokok.')
                        ->required()
                        ->live(),
                    static::rupiahInput('platform_fee_fixed_amount')
                        ->label('Nominal biaya platform')
                        ->helperText('Per transaksi. Isi 0 bila platform tidak memungut biaya.')
                        ->minValue(0)
                        ->maxValue(PaymentFeeCalculator::MAX_AMOUNT)
                        ->default(0)
                        ->required()
                        ->live(onBlur: true)
                        ->dehydratedWhenHidden()
                        ->visible(fn (Get $get): bool => PaymentFeeFormState::mode($get('platform_fee_mode')) === PlatformFeeMode::Fixed),
                    static::percentInput('platform_fee_percent', 'Persentase biaya platform', 100)
                        ->helperText('Dari nominal pokok. Contoh 1 berarti 1%.')
                        ->visible(fn (Get $get): bool => PaymentFeeFormState::mode($get('platform_fee_mode')) === PlatformFeeMode::Percentage),
                ]),
            Fieldset::make('MDR QRIS')
                ->schema([
                    static::percentInput('mdr_percent', 'Tarif MDR QRIS', PaymentFeeCalculator::MAX_MDR_BASIS_POINTS / 100, 0.7)
                        ->helperText('Ikuti tarif pada kontrak acquirer QRIS. Dihitung dari total yang dibayar.'),
                ]),
            Fieldset::make('Siapa yang menanggung biaya?')
                ->schema([
                    ToggleButtons::make('payer_mode')
                        ->hiddenLabel()
                        ->options(PaymentFeeFormState::payerModeOptions($purpose))
                        ->default(PaymentFeeFormState::PAYER_ALL)
                        ->inline()
                        ->required()
                        ->live()
                        ->dehydrated(false)
                        ->afterStateUpdated(function (mixed $state, Set $set): void {
                            $percent = PaymentFeeFormState::presetPayerPercent($state);

                            if ($percent !== null) {
                                $set('payer_percent', $percent);
                            }
                        })
                        ->helperText($purpose === PaymentFeePurpose::Subscription
                            ? 'Biaya yang dibagi adalah MDR QRIS.'
                            : 'Biaya yang dibagi adalah MDR QRIS ditambah biaya platform.')
                        ->columnSpanFull(),
                    static::percentInput('payer_percent', 'Porsi biaya ditanggung ' . $purpose->payerLabel(), 100, 100)
                        ->visible(fn (Get $get): bool => $get('payer_mode') === PaymentFeeFormState::PAYER_CUSTOM),
                    Text::make(fn (Get $get): string => static::burdenSummary($purpose, $get('payer_percent')))
                        ->weight('bold'),
                ]),
        ];
    }

    /**
     * @return array<int, TextInput>
     */
    public static function withdrawalFields(bool $required, bool $global): array
    {
        $service = app(SsbWithdrawalService::class);

        return [
            static::rupiahInput('min_withdrawal_amount')
                ->label('Minimum penarikan')
                ->helperText($global
                    ? 'Nominal terkecil dalam satu pengajuan penarikan.'
                    : fn (): string => 'Kosong = memakai global (' . RupiahFormatter::format($service->globalMinimumAmount()) . ').')
                ->required($required)
                ->minValue(1)
                ->maxValue(self::MAX_WITHDRAWAL_AMOUNT),
            static::rupiahInput('reserve_amount')
                ->label('Saldo mengendap')
                ->helperText($global
                    ? 'Bagian saldo dompet yang tetap tertahan dan tidak dapat ditarik. Isi 0 bila tidak ada.'
                    : fn (): string => 'Kosong = memakai global (' . RupiahFormatter::format($service->globalReserveAmount()) . ').')
                ->required($required)
                ->minValue(0)
                ->maxValue(self::MAX_WITHDRAWAL_AMOUNT),
        ];
    }

    /**
     * @return array<int, Toggle|Callout|Select|TextInput>
     */
    protected static function globalAutoWithdrawalFields(): array
    {
        return [
            Toggle::make('auto_withdrawal_enabled')
                ->label('Penarikan otomatis')
                ->helperText('Sistem memeriksa setiap hari pada jam yang diatur di bawah dan mengajukan seluruh saldo yang dapat ditarik ke rekening utama SSB. Transfer tetap diproses manual oleh Platform.'),
            Callout::make('Tombol penarikan di dashboard SSB disembunyikan')
                ->description('SSB yang penarikan otomatisnya nonaktif tidak bisa mengajukan penarikan.')
                ->warning(),
            Select::make('auto_withdrawal_time')
                ->label('Jam penarikan otomatis (WIB)')
                ->options(static::autoWithdrawalTimeOptions())
                ->searchable()
                ->selectablePlaceholder(false)
                ->required()
                ->helperText('Berlaku untuk semua SSB. Notifikasi ke SSB dan Platform dikirim sekitar jam ini.'),
            static::autoWithdrawalIntervalInput()
                ->helperText('Dihitung per hari kalender WIB sejak penarikan terakhir. Juga dipakai SSB yang diaktifkan khusus tanpa jarak sendiri.')
                ->required(),
        ];
    }

    /**
     * @return array<int, ToggleButtons|TextInput>
     */
    protected static function tenantAutoWithdrawalFields(): array
    {
        $service = app(SsbWithdrawalService::class);

        return [
            ToggleButtons::make('auto_withdrawal_mode')
                ->label('Penarikan otomatis')
                ->options([
                    self::AUTO_INHERIT => 'Ikut global',
                    self::AUTO_ON => 'Aktif',
                    self::AUTO_OFF => 'Nonaktif',
                ])
                ->default(self::AUTO_INHERIT)
                ->inline()
                ->required()
                ->live()
                ->helperText(fn (): string => 'Global saat ini ' . ($service->autoWithdrawalEnabled() ? 'aktif' : 'nonaktif')
                    . '. Pilih Aktif untuk memproses SSB ini walaupun global nonaktif. Jika nonaktif, SSB ini tidak bisa mengajukan penarikan.'),
            static::autoWithdrawalIntervalInput()
                ->helperText(fn (): string => 'Dihitung per hari kalender WIB sejak penarikan terakhir. Kosong = memakai global (' . $service->autoWithdrawalIntervalDays() . ' hari).')
                ->visible(fn (Get $get): bool => $get('auto_withdrawal_mode') === self::AUTO_ON),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected static function autoWithdrawalTimeOptions(): array
    {
        return collect(range(0, 24 * 60 - 1, SsbWithdrawalService::AUTO_TIME_STEP_MINUTES))
            ->map(fn (int $minutes): string => sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60))
            ->mapWithKeys(fn (string $time): array => [$time => $time . ' WIB'])
            ->all();
    }

    protected static function autoWithdrawalIntervalInput(): TextInput
    {
        return TextInput::make('auto_withdrawal_interval_days')
            ->label('Jarak penarikan otomatis (hari)')
            ->suffix('hari')
            ->numeric()
            ->integer()
            ->minValue(1)
            ->maxValue(SsbWithdrawalService::MAX_AUTO_INTERVAL_DAYS);
    }

    protected static function managesSubscriptionFees(): bool
    {
        return app(DeploymentModePolicy::class)->subscriptionBillingEnabled();
    }

    protected static function hasCustomSettings(Tenant $tenant): bool
    {
        return $tenant->studentBillFeePolicy instanceof PaymentFeePolicy
            || app(SsbWithdrawalService::class)->hasTenantRules($tenant);
    }

    /**
     * @return array<int, TextInput>
     */
    protected static function simulationInputs(string $name, string $label): array
    {
        return [
            static::rupiahInput($name)
                ->label($label)
                ->minValue(1)
                ->live(onBlur: true)
                ->dehydrated(false),
        ];
    }

    /**
     * Whole-Rupiah input shown with a dot as thousands separator (100.000); the stored state stays a plain integer.
     */
    protected static function rupiahInput(string $name): TextInput
    {
        return TextInput::make($name)
            ->prefix('Rp')
            ->mask(RawJs::make(<<<'JS'
                $money($input, ',', '.', 0)
                JS))
            ->stripCharacters('.')
            ->numeric()
            ->integer();
    }

    protected static function percentInput(string $name, string $label, float | int $max, float $default = 0): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->maxValue($max)
            ->step(0.01)
            ->suffix('%')
            ->default($default)
            ->required()
            ->live(onBlur: true)
            ->dehydratedWhenHidden();
    }

    protected static function burdenSummary(PaymentFeePurpose $purpose, mixed $payerPercent): string
    {
        $payerBasisPoints = min(10_000, max(0, BasisPointFormatter::fromPercent($payerPercent)));

        return $purpose->payerLabel() . ' ' . BasisPointFormatter::format($payerBasisPoints)
            . ' · ' . $purpose->receiverLabel() . ' ' . BasisPointFormatter::format(10_000 - $payerBasisPoints);
    }

    protected function burdenLabel(PaymentFeePolicy $policy): string
    {
        return match (true) {
            $policy->payer_share_basis_points >= 10_000 => 'Siswa',
            $policy->payer_share_basis_points <= 0 => 'SSB',
            default => static::burdenSummary($policy->purpose, BasisPointFormatter::toPercent($policy->payer_share_basis_points)),
        };
    }

    protected function effectivePolicy(Tenant $tenant): PaymentFeePolicy
    {
        return $tenant->studentBillFeePolicy
            ?? app(QueryMemo::class)->remember(
                'payment_fee_policies',
                'global:student-bill',
                fn (): PaymentFeePolicy => app(PaymentFeePolicyResolver::class)->resolve(PaymentFeePurpose::StudentBill),
            );
    }

    /**
     * @return array<string, mixed>
     */
    protected function currentState(): array
    {
        $resolver = app(PaymentFeePolicyResolver::class);

        return [
            'student_bill' => PaymentFeeFormState::fromPolicy($resolver->resolve(PaymentFeePurpose::StudentBill)),
            'competition' => PaymentFeeFormState::fromPolicy($resolver->resolve(PaymentFeePurpose::Competition)),
            'subscription' => PaymentFeeFormState::fromPolicy($resolver->resolve(PaymentFeePurpose::Subscription)),
            'withdrawal' => [
                'min_withdrawal_amount' => app(SsbWithdrawalService::class)->globalMinimumAmount(),
                'reserve_amount' => app(SsbWithdrawalService::class)->globalReserveAmount(),
                'auto_withdrawal_enabled' => app(SsbWithdrawalService::class)->autoWithdrawalEnabled(),
                'auto_withdrawal_interval_days' => app(SsbWithdrawalService::class)->autoWithdrawalIntervalDays(),
                'auto_withdrawal_time' => app(SsbWithdrawalService::class)->autoWithdrawalTime(),
            ],
            'sim_student_bill' => PaymentFeePurpose::StudentBill->sampleAmount(),
            'sim_competition' => PaymentFeePurpose::Competition->sampleAmount(),
            'sim_subscription' => PaymentFeePurpose::Subscription->sampleAmount(),
        ];
    }

    /**
     * @param  Closure(PlatformUser): void  $operation
     */
    protected function guarded(Closure $operation): bool
    {
        $actor = auth('platform')->user();

        abort_unless($actor instanceof PlatformUser, 403);

        try {
            $operation($actor);

            return true;
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title('Kebijakan biaya tidak dapat disimpan')
                ->body(collect($exception->errors())->flatten()->first())
                ->send();

            return false;
        }
    }
}
