<?php

namespace App\Filament\App\Resources\BillTypes;

use App\Filament\App\Resources\TenantResource;
use App\Models\BillType;
use App\Services\NameCodeGenerator;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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

    protected static string $viewPermission = 'bill_type.view';

    protected static ?string $createPermission = 'bill_type.manage';

    protected static ?string $updatePermission = 'bill_type.manage';

    protected static array $formFields = ['name' => 'text', 'code' => 'text', 'default_amount' => 'number', 'billing_cycle' => 'text', 'description' => 'textarea', 'is_active' => 'boolean'];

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
                ->afterStateUpdated(fn (Set $set, ?string $state): mixed => $set('code', static::generateCode($state))),
            TextInput::make('code')
                ->label('Kode tagihan')
                ->helperText('Kode otomatis dari nama dengan suffix angka acak 6 digit dan tidak dapat diubah manual.')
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
                ->numeric()
                ->minValue(0)
                ->required(),
            Select::make('billing_cycle')
                ->label('Siklus tagihan')
                ->options([
                    'weekly' => 'Mingguan',
                    'monthly' => 'Bulanan',
                    'quarterly' => 'Per 3 bulan',
                    'four_monthly' => 'Per 4 bulan',
                    'yearly' => 'Tahunan',
                ])
                ->required(),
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
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge(),
        ]);
    }

    /** @return array<string, string> */
    public static function billingCycleLabels(): array
    {
        return [
            'weekly' => 'Mingguan',
            'monthly' => 'Bulanan',
            'quarterly' => 'Per 3 bulan',
            'four_monthly' => 'Per 4 bulan',
            'yearly' => 'Tahunan',
        ];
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

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageBillTypes::route('/'),
        ];
    }
}
