<?php

namespace App\Filament\Lts\Resources\Zones;

use App\Contracts\AdministrativeRegionProvider;
use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Zones\Pages\CreateLtsZone;
use App\Filament\Lts\Resources\Zones\Pages\EditLtsZone;
use App\Filament\Lts\Resources\Zones\Pages\ListLtsZones;
use App\Models\LtsRegion;
use App\Models\LtsZone;
use App\Models\LtsZoneRegency;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class LtsZoneResource extends LtsResource
{
    protected static ?string $slug = 'zones';

    protected static ?string $model = LtsZone::class;

    protected static ?string $viewPermission = 'regions.view';

    protected static ?string $managePermission = 'regions.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string | UnitEnum | null $navigationGroup = 'Wilayah LTS';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Zona LTS';

    protected static ?string $modelLabel = 'Zona LTS';

    protected static ?string $pluralModelLabel = 'Zona LTS';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Zona LTS')
                ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                ->columnSpanFull()
                ->schema([
                    Select::make('lts_region_id')
                        ->label('Wilayah LTS')
                        ->options(fn (): array => LtsRegion::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('Pilih wilayah LTS')
                        ->searchable()
                        ->searchPrompt('Cari wilayah LTS...')
                        ->searchDebounce(250)
                        ->native(false)
                        ->required()
                        ->rule(fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            if (blank($value)) {
                                return;
                            }

                            $region = LtsRegion::query()->whereKey($value)->first();

                            if (! $region instanceof LtsRegion) {
                                $fail('Wilayah LTS yang dipilih tidak ditemukan.');

                                return;
                            }

                            $isUnchangedExistingRegion = $record instanceof LtsZone
                                && (string) $record->lts_region_id === (string) $region->getKey();

                            if (! $isUnchangedExistingRegion && ! $region->is_active) {
                                $fail('Wilayah LTS yang dipilih sedang nonaktif. Aktifkan Wilayah LTS tersebut terlebih dahulu atau pilih Wilayah LTS lain.');
                            }
                        })
                        ->validationMessages([
                            'required' => 'Wilayah LTS wajib dipilih.',
                        ]),
                    TextInput::make('name')
                        ->label('Nama zona')
                        ->placeholder('Contoh: Zona Jabodetabek')
                        ->required()
                        ->maxLength(150)
                        ->unique(
                            table: LtsZone::class,
                            column: 'name',
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('lts_region_id', $get('lts_region_id')),
                        )
                        ->validationMessages([
                            'required' => 'Nama zona wajib diisi.',
                            'max' => 'Nama zona maksimal 150 karakter.',
                            'unique' => 'Nama zona sudah digunakan di Wilayah LTS ini. Gunakan nama yang berbeda.',
                        ]),
                    Textarea::make('description')->label('Deskripsi')->rows(3)->maxLength(2000)->columnSpanFull(),
                    Toggle::make('is_active')->label('Zona aktif')->default(true),
                ]),
            Section::make('Cakupan Kabupaten / Kota')
                ->description('Pilih satu provinsi pada setiap baris, lalu pilih satu atau beberapa Kabupaten/Kota. Gunakan "Pilih semua kota" untuk mengisi semua Kabupaten/Kota yang tersedia secara otomatis. Setiap Kabupaten/Kota hanya dapat ditetapkan ke satu Zona LTS.')
                ->columnSpanFull()
                ->extraAttributes(['class' => 'lts-zone-coverage'])
                ->schema([
                    Repeater::make('coverage')
                        ->label('Provinsi dan Kabupaten / Kota yang tercakup')
                        ->hintActions([
                            Action::make('selectAllCitiesGlobal')
                                ->label('Pilih semua kota')
                                ->icon(Heroicon::OutlinedCheckCircle)
                                ->action(function (Repeater $component, AdministrativeRegionProvider $regions, ?Model $record = null): void {
                                    self::selectAllCitiesForCoverage($component, $regions, $record instanceof LtsZone ? $record : null);
                                }),
                            Action::make('clearCoverage')
                                ->label('Kosongkan')
                                ->color('danger')
                                ->icon(Heroicon::OutlinedTrash)
                                ->visible(fn (Repeater $component): bool => filled($component->getRawState()))
                                ->action(function (Repeater $component): void {
                                    self::applyCoverageState($component, []);
                                }),
                        ])
                        ->schema([
                            Select::make('province_code')
                                ->label('Provinsi')
                                ->options(fn (AdministrativeRegionProvider $regions): array => self::options($regions->provinces()))
                                ->placeholder('Pilih provinsi')
                                ->searchable()
                                ->searchPrompt('Ketik nama provinsi...')
                                ->noSearchResultsMessage('Provinsi tidak ditemukan')
                                ->searchDebounce(250)
                                ->native(false)
                                ->live()
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                ->afterStateUpdated(fn (Set $set) => $set('regency_codes', []))
                                ->required()
                                ->validationMessages([
                                    'required' => 'Provinsi wajib dipilih.',
                                ]),
                            Select::make('regency_codes')
                                ->label('Kabupaten / Kota')
                                ->options(fn (Get $get, AdministrativeRegionProvider $regions, ?Model $record): array => $get('province_code')
                                    ? self::regencyOptionsWithZoneContext(
                                        (string) $get('province_code'),
                                        $regions,
                                        $record instanceof LtsZone ? $record : null,
                                    )
                                    : [])
                                ->placeholder(fn (Get $get): string => blank($get('province_code'))
                                    ? 'Pilih provinsi terlebih dahulu'
                                    : 'Pilih satu atau beberapa Kabupaten / Kota')
                                ->multiple()
                                ->searchable()
                                ->searchPrompt('Ketik nama kabupaten / kota...')
                                ->noOptionsMessage('Pilih provinsi untuk memuat kabupaten / kota')
                                ->noSearchResultsMessage('Kabupaten / kota tidak ditemukan')
                                ->searchDebounce(250)
                                ->optionsLimit(600)
                                ->native(false)
                                ->disabled(fn (Get $get): bool => blank($get('province_code')))
                                ->helperText('Pilih beberapa kota sekaligus, atau pilih semua kota di provinsi ini.')
                                ->hintActions([
                                    Action::make('selectAllCities')
                                        ->label('Pilih semua kota')
                                        ->icon(Heroicon::OutlinedCheckCircle)
                                        ->visible(fn (Get $get): bool => filled($get('province_code')))
                                        ->action(function (Get $get, Set $set, AdministrativeRegionProvider $regions, ?Model $record = null): void {
                                            $provinceCode = $get('province_code');

                                            if (blank($provinceCode)) {
                                                return;
                                            }

                                            $assignedElsewhere = self::assignedRegencyCodesOutsideZone($record instanceof LtsZone ? $record : null);
                                            [$available, $skippedCount] = self::availableRegencyCodesForProvince(
                                                (string) $provinceCode,
                                                $regions,
                                                $assignedElsewhere,
                                            );

                                            if ($available === []) {
                                                Notification::make()
                                                    ->warning()
                                                    ->title('Tidak ada Kabupaten/Kota tersisa')
                                                    ->body('Semua Kabupaten/Kota di provinsi ini sudah tercakup oleh Zona LTS lain.')
                                                    ->send();

                                                return;
                                            }

                                            $set('regency_codes', $available, shouldCallUpdatedHooks: true);

                                            if ($skippedCount > 0) {
                                                Notification::make()
                                                    ->info()
                                                    ->title('Sebagian Kabupaten/Kota dilewati')
                                                    ->body("{$skippedCount} Kabupaten/Kota dilewati karena sudah tercakup oleh Zona LTS lain.")
                                                    ->send();
                                            }
                                        }),
                                    Action::make('clearCities')
                                        ->label('Kosongkan')
                                        ->color('gray')
                                        ->visible(fn (Get $get): bool => filled($get('regency_codes')))
                                        ->action(fn (Set $set): mixed => $set('regency_codes', [], shouldCallUpdatedHooks: true)),
                                ])
                                ->required()
                                ->minItems(1)
                                ->validationMessages([
                                    'required' => 'Pilih minimal satu Kabupaten / Kota.',
                                    'min' => 'Pilih minimal satu Kabupaten / Kota pada provinsi ini.',
                                ]),
                        ])
                        ->columns(['default' => 1, 'lg' => 2])
                        ->addActionLabel('Tambah provinsi')
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->rule(fn (Get $get, AdministrativeRegionProvider $regions, ?Model $record): Closure => self::coverageValidationRule(
                            $get,
                            $regions,
                            $record instanceof LtsZone ? $record : null,
                        )),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama zona')->searchable()->sortable()->wrap(),
                TextColumn::make('region.name')->label('Wilayah LTS')->sortable(),
                TextColumn::make('regencyCoverages.regency_code')
                    ->label('Kabupaten / Kota')
                    ->state(function (LtsZone $record, AdministrativeRegionProvider $regions): string {
                        $codes = $record->regencyCoverages->pluck('regency_code')->map(fn ($code): string => (string) $code)->all();
                        $names = collect($regions->findRegencies(array_values($codes)))->pluck('name')->all();

                        return $names === [] ? 'Belum ada cakupan' : implode(', ', $names);
                    })
                    ->wrap(),
                TextColumn::make('is_active')->label('Status')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->recordActions([EditAction::make()->visible(fn (LtsZone $record): bool => static::canEdit($record))])
            ->emptyStateHeading('Belum ada Zona LTS')
            ->emptyStateDescription('Buat Zona LTS dan tetapkan cakupan Kabupaten/Kota.')
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLtsZones::route('/'),
            'create' => CreateLtsZone::route('/create'),
            'edit' => EditLtsZone::route('/{record}/edit'),
        ];
    }

    /** @param list<array{code: string, name: string}> $rows
     * @return array<string, string>
     */
    private static function options(array $rows): array
    {
        $options = [];

        foreach ($rows as $row) {
            $options[(string) $row['code']] = $row['name'];
        }

        return $options;
    }

    private static function selectAllCitiesForCoverage(
        Repeater $component,
        AdministrativeRegionProvider $regions,
        ?LtsZone $editingZone = null,
    ): void {
        $existingItems = is_array($component->getRawState()) ? $component->getRawState() : [];
        $assignedElsewhere = self::assignedRegencyCodesOutsideZone($editingZone);
        $items = [];
        $skippedCities = 0;
        $hasSelectedProvinces = collect($existingItems)
            ->contains(fn (mixed $item): bool => is_array($item) && filled($item['province_code'] ?? null));

        if ($hasSelectedProvinces) {
            foreach ($existingItems as $itemKey => $item) {
                if (! is_array($item) || blank($item['province_code'] ?? null)) {
                    continue;
                }

                $provinceCode = (string) $item['province_code'];
                [$available, $skipped] = self::availableRegencyCodesForProvince($provinceCode, $regions, $assignedElsewhere);
                $skippedCities += $skipped;

                $items[$itemKey] = [
                    'province_code' => $provinceCode,
                    'regency_codes' => $available,
                ];
            }
        } else {
            foreach ($regions->provinces() as $province) {
                $provinceCode = (string) $province['code'];
                [$available, $skipped] = self::availableRegencyCodesForProvince($provinceCode, $regions, $assignedElsewhere);
                $skippedCities += $skipped;

                if ($available === []) {
                    continue;
                }

                $key = $component->generateUuid() ?? count($items);
                $items[$key] = [
                    'province_code' => $provinceCode,
                    'regency_codes' => $available,
                ];
            }
        }

        self::applyCoverageState($component, $items);

        if ($items === [] || collect($items)->every(fn (array $row): bool => $row['regency_codes'] === [])) {
            Notification::make()
                ->warning()
                ->title('Tidak ada Kabupaten/Kota yang tersedia')
                ->body('Semua Kabupaten/Kota yang dipilih sudah tercakup oleh Zona LTS lain.')
                ->send();

            return;
        }

        if ($skippedCities > 0) {
            Notification::make()
                ->info()
                ->title('Sebagian Kabupaten/Kota dilewati')
                ->body("{$skippedCities} Kabupaten/Kota dilewati karena sudah tercakup oleh Zona LTS lain.")
                ->send();
        }
    }

    /** @param array<string|int, array<string, mixed>> $items */
    private static function applyCoverageState(Repeater $component, array $items): void
    {
        $component->rawState($items);

        foreach ($items as $itemKey => $itemState) {
            $component->getChildSchema($itemKey)->fill($itemState);
        }

        $component->collapsed(false, shouldMakeComponentCollapsible: false);
        $component->callAfterStateUpdated();

        if ($component->shouldPartiallyRenderAfterActionsCalled()) {
            $component->partiallyRender();
        }
    }

    public static function remapFormValidationException(ValidationException $exception): ValidationException
    {
        $prefixed = [];

        foreach ($exception->errors() as $key => $messages) {
            $mappedKey = str_starts_with($key, 'data.') ? $key : 'data.' . $key;
            $prefixed[$mappedKey] = $messages;
        }

        Notification::make()
            ->danger()
            ->title('Gagal menyimpan Zona LTS')
            ->body(implode(' ', Arr::flatten($exception->errors())))
            ->send();

        return ValidationException::withMessages($prefixed);
    }

    /**
     * @return array<string, string>
     */
    private static function regencyOptionsWithZoneContext(
        string $provinceCode,
        AdministrativeRegionProvider $regions,
        ?LtsZone $editingZone,
    ): array {
        $regencies = $regions->regencies($provinceCode);
        $codes = array_map(static fn (array $row): string => (string) $row['code'], $regencies);
        $editingZoneId = $editingZone instanceof LtsZone ? $editingZone->getKey() : null;
        $assignedRows = LtsZoneRegency::query()
            ->with('zone:id,name')
            ->whereIn('regency_code', $codes)
            ->when($editingZoneId !== null, fn ($query) => $query->where('lts_zone_id', '!=', $editingZoneId))
            ->get();
        $assignedZonesByCode = [];

        foreach ($assignedRows as $assignedRow) {
            $assignedZonesByCode[(string) $assignedRow->regency_code] = $assignedRow->zone instanceof LtsZone
                ? $assignedRow->zone->name
                : 'Zona lain';
        }

        $options = [];

        foreach ($regencies as $regency) {
            $code = (string) $regency['code'];
            $label = $regency['name'];

            if (isset($assignedZonesByCode[$code])) {
                $label .= ' (Sudah di ' . $assignedZonesByCode[$code] . ')';
            }

            $options[$code] = $label;
        }

        return $options;
    }

    private static function coverageValidationRule(
        Get $get,
        AdministrativeRegionProvider $regions,
        ?LtsZone $editingZone,
    ): Closure {
        return static function (string $attribute, mixed $value, Closure $fail) use ($get, $regions, $editingZone): void {
            if (! is_array($value) || $value === []) {
                return;
            }

            $allInputCodes = [];
            $seenProvinces = [];
            $seenCities = [];

            foreach ($value as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $provinceCode = (string) ($row['province_code'] ?? '');

                if ($provinceCode !== '') {
                    if (in_array($provinceCode, $seenProvinces, true)) {
                        $fail('Provinsi yang sama tidak boleh dipilih lebih dari satu baris.');

                        return;
                    }

                    $seenProvinces[] = $provinceCode;
                }

                $rowCodes = $row['regency_codes'] ?? [];

                if (! is_array($rowCodes)) {
                    continue;
                }

                foreach ($rowCodes as $code) {
                    if (! is_string($code) || $code === '') {
                        continue;
                    }

                    if (in_array($code, $seenCities, true)) {
                        $fail('Kabupaten/Kota yang sama tidak boleh dipilih lebih dari satu kali.');

                        return;
                    }

                    $seenCities[] = $code;
                    $allInputCodes[] = $code;
                }
            }

            if ($allInputCodes === []) {
                return;
            }

            $regenciesByCode = collect($regions->findRegencies($allInputCodes))->keyBy('code');
            $missingCodes = [];

            foreach ($value as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $provinceCode = (string) ($row['province_code'] ?? '');
                $rowCodes = $row['regency_codes'] ?? [];

                if (! is_array($rowCodes)) {
                    continue;
                }

                foreach ($rowCodes as $code) {
                    if (! is_string($code) || $code === '') {
                        continue;
                    }

                    $regency = $regenciesByCode->get($code);

                    if (! is_array($regency)) {
                        $missingCodes[] = $code;

                        continue;
                    }

                    if ($provinceCode !== '' && $provinceCode !== substr($regency['code'], 0, 2)) {
                        $fail('Kabupaten/Kota yang dipilih harus sesuai dengan Provinsi pada baris tersebut.');

                        return;
                    }
                }
            }

            if ($missingCodes !== []) {
                $fail('Data Kabupaten/Kota (' . implode(', ', array_unique($missingCodes)) . ') tidak ditemukan di database wilayah. Pastikan data wilayah Indonesia sudah diisi.');

                return;
            }

            $currentCodes = $editingZone instanceof LtsZone
                ? $editingZone->regencyCoverages()->pluck('regency_code')->all()
                : [];
            $hasAddedCodes = array_diff($allInputCodes, $currentCodes) !== [];
            $regionId = $get('lts_region_id');
            $region = filled($regionId) ? LtsRegion::query()->whereKey($regionId)->first() : null;
            $zoneIsActive = (bool) ($get('is_active') ?? true);

            if ($hasAddedCodes && $region instanceof LtsRegion && ! $region->is_active) {
                $fail('Wilayah LTS sedang nonaktif. Aktifkan Wilayah LTS terlebih dahulu sebelum menambah cakupan Kabupaten/Kota.');

                return;
            }

            if ($hasAddedCodes && ! $zoneIsActive) {
                $fail('Aktifkan toggle "Zona aktif" terlebih dahulu sebelum menambah cakupan Kabupaten/Kota baru.');

                return;
            }

            $editingZoneId = $editingZone instanceof LtsZone ? $editingZone->getKey() : null;
            $conflicts = LtsZoneRegency::query()
                ->with('zone:id,name')
                ->whereIn('regency_code', $allInputCodes)
                ->when($editingZoneId !== null, fn ($query) => $query->where('lts_zone_id', '!=', $editingZoneId))
                ->get();

            if ($conflicts->isNotEmpty()) {
                $conflictLabels = $conflicts
                    ->map(static function (LtsZoneRegency $conflict) use ($regenciesByCode): string {
                        $regencyName = $regenciesByCode->get($conflict->regency_code)['name'] ?? $conflict->regency_code;
                        $zoneName = $conflict->zone instanceof LtsZone ? $conflict->zone->name : null;

                        return filled($zoneName) ? "{$regencyName} ({$zoneName})" : $regencyName;
                    })
                    ->unique()
                    ->implode(', ');

                $fail("Kabupaten/Kota berikut sudah tercakup oleh Zona LTS lain: {$conflictLabels}. Hapus kota tersebut atau pilih kota lain.");
            }
        };
    }

    /** @return array<string, true> */
    private static function assignedRegencyCodesOutsideZone(?LtsZone $editingZone): array
    {
        return LtsZoneRegency::query()
            ->when($editingZone instanceof LtsZone, fn ($query) => $query->where('lts_zone_id', '!=', $editingZone->getKey()))
            ->pluck('regency_code')
            ->mapWithKeys(static fn (mixed $code): array => [(string) $code => true])
            ->all();
    }

    /**
     * @param  array<string, true>  $assignedElsewhere
     * @return array{0: list<string>, 1: int}
     */
    private static function availableRegencyCodesForProvince(
        string $provinceCode,
        AdministrativeRegionProvider $regions,
        array $assignedElsewhere,
    ): array {
        $allCodes = array_column($regions->regencies($provinceCode), 'code');
        $available = [];
        $skipped = 0;

        foreach ($allCodes as $code) {
            $code = (string) $code;

            if (isset($assignedElsewhere[$code])) {
                $skipped++;

                continue;
            }

            $available[] = $code;
        }

        return [$available, $skipped];
    }
}
