<?php

namespace App\Filament\App\Resources\Scholarships;

use App\Filament\App\Resources\TenantResource;
use App\Models\Scholarship;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ScholarshipResource extends TenantResource
{
    protected static ?string $model = Scholarship::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Data Beasiswa';

    protected static ?string $modelLabel = 'Beasiswa';

    protected static ?string $pluralModelLabel = 'Beasiswa';

    protected static string $viewPermission = 'scholarship.view';

    protected static ?string $createPermission = 'scholarship.manage';

    protected static ?string $updatePermission = 'scholarship.manage';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            TextInput::make('name')
                ->label('Nama beasiswa')
                ->required()
                ->maxLength(150),
            Select::make('discount_type')
                ->label('Jenis diskon')
                ->options([
                    'full' => 'Gratis penuh (100%)',
                    'percentage' => 'Persentase (%)',
                    'fixed' => 'Nominal tetap (Rp)',
                ])
                ->helperText('Gratis penuh membebaskan seluruh tagihan. Pilih persentase atau nominal jika hanya sebagian.')
                ->live()
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    if ($state === 'full') {
                        $set('discount_value', null);
                    }
                })
                ->required(),
            TextInput::make('discount_value')
                ->label('Nilai diskon')
                ->numeric()
                ->prefix(fn (Get $get): ?string => $get('discount_type') === 'fixed' ? 'Rp' : null)
                ->mask(fn (Get $get): ?RawJs => $get('discount_type') === 'fixed'
                    ? RawJs::make('$money($input, \',\', \'.\', 0)')
                    : null)
                ->stripCharacters('.')
                ->dehydrateStateUsing(fn (mixed $state): mixed => filled($state) ? str_replace('.', '', (string) $state) : null)
                ->minValue(0)
                ->maxValue(fn (Get $get): ?int => $get('discount_type') === 'percentage' ? 100 : null)
                ->suffix(fn (Get $get): ?string => match ($get('discount_type')) {
                    'percentage' => '%',
                    'fixed' => null,
                    default => null,
                })
                ->helperText(fn (Get $get): string => match ($get('discount_type')) {
                    'full' => 'Tidak perlu diisi karena beasiswa ini membebaskan 100% tagihan.',
                    'percentage' => 'Masukkan angka persentase diskon. Contoh: 25 berarti diskon 25%.',
                    'fixed' => 'Masukkan nominal rupiah. Contoh: 100000 berarti potongan Rp100.000.',
                    default => 'Pilih jenis diskon terlebih dahulu.',
                })
                ->required(fn (Get $get): bool => in_array($get('discount_type'), ['percentage', 'fixed'], true))
                ->disabled(fn (Get $get): bool => $get('discount_type') === 'full')
                ->live()
                ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                    if ($get('discount_type') === 'percentage' && is_numeric($state) && (float) $state > 100) {
                        $set('discount_value', 100);
                    }
                })
                ->nullable(),
            Toggle::make('is_active')
                ->label('Status aktif')
                ->default(true),
            Textarea::make('notes')
                ->label('Catatan')
                ->rows(3),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('name')
                ->label('Nama beasiswa')
                ->searchable()
                ->sortable(),
            TextColumn::make('discount_type')
                ->label('Jenis diskon')
                ->formatStateUsing(fn (string $state): string => match ($state) {
                    'full' => 'Gratis penuh',
                    'percentage' => 'Persentase',
                    'fixed' => 'Nominal tetap',
                    default => $state,
                })
                ->badge(),
            TextColumn::make('discount_value')
                ->label('Nilai diskon')
                ->state(fn (Scholarship $record): string => match ($record->discount_type) {
                    'full' => '100% (Gratis penuh)',
                    'percentage' => number_format((float) $record->discount_value, 0, ',', '.') . '%',
                    'fixed' => 'Rp' . number_format((float) $record->discount_value, 0, ',', '.'),
                    default => '-',
                }),
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge(),
        ]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\ScholarshipBillTypesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageScholarships::route('/'),
        ];
    }
}
