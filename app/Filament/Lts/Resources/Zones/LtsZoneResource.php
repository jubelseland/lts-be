<?php

namespace App\Filament\Lts\Resources\Zones;

use App\Contracts\AdministrativeRegionProvider;
use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Zones\Pages\CreateLtsZone;
use App\Filament\Lts\Resources\Zones\Pages\EditLtsZone;
use App\Filament\Lts\Resources\Zones\Pages\ListLtsZones;
use App\Models\LtsRegion;
use App\Models\LtsZone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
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
                        ->required(),
                    TextInput::make('name')->label('Nama zona')->placeholder('Contoh: Zona Jabodetabek')->required()->maxLength(150),
                    Textarea::make('description')->label('Deskripsi')->rows(3)->maxLength(2000)->columnSpanFull(),
                    Toggle::make('is_active')->label('Zona aktif')->default(true),
                ]),
            Section::make('Cakupan Kabupaten / Kota')
                ->description('Pilih satu provinsi pada setiap baris, lalu pilih satu atau beberapa Kabupaten/Kota. Tambahkan provinsi lain untuk memperluas cakupan. Setiap Kabupaten/Kota hanya dapat ditetapkan ke satu Zona LTS.')
                ->columnSpanFull()
                ->extraAttributes(['class' => 'lts-zone-coverage'])
                ->schema([
                    Repeater::make('coverage')
                        ->label('Provinsi dan Kabupaten / Kota yang tercakup')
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
                                ->required(),
                            Select::make('regency_codes')
                                ->label('Kabupaten / Kota')
                                ->options(fn (Get $get, AdministrativeRegionProvider $regions): array => $get('province_code')
                                    ? self::options($regions->regencies((string) $get('province_code')))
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
                                ->hintAction(Action::make('selectAllCities')
                                    ->label('Pilih semua kota')
                                    ->icon(Heroicon::OutlinedCheckCircle)
                                    ->visible(fn (Get $get): bool => filled($get('province_code')))
                                    ->action(function (Get $get, Set $set, AdministrativeRegionProvider $regions): void {
                                        $provinceCode = $get('province_code');

                                        if (blank($provinceCode)) {
                                            return;
                                        }

                                        $codes = array_column($regions->regencies((string) $provinceCode), 'code');

                                        $set('regency_codes', $codes, shouldCallUpdatedHooks: true);
                                    }))
                                ->required(),
                        ])
                        ->columns(['default' => 1, 'lg' => 2])
                        ->addActionLabel('Tambah provinsi')
                        ->defaultItems(0)
                        ->reorderable(false),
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
}
