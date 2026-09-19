<?php

namespace App\Filament\App\Resources\AgeClasses;

use App\Filament\App\Resources\TenantResource;
use App\Models\AgeClass;
use App\Services\NameCodeGenerator;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

class AgeClassResource extends TenantResource
{
    protected static ?string $model = AgeClass::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Siswa';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Kelompok Usia';

    protected static ?string $modelLabel = 'Kelompok Usia';

    protected static ?string $pluralModelLabel = 'Kelompok Usia';

    protected static string $viewPermission = 'age_class.view';

    protected static ?string $createPermission = 'age_class.create';

    protected static ?string $updatePermission = 'age_class.update';

    protected static ?string $deletePermission = 'age_class.delete';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Kelompok Usia')
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->label('Nama Kelompok Usia')
                        ->placeholder('Contoh: Usia 12')
                        ->required()
                        ->maxLength(100)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, ?string $state): mixed => $set('code', static::generateCode($state))),
                    TextInput::make('age')
                        ->label('Usia')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->required()
                        ->scopedUnique(
                            AgeClass::class,
                            'age',
                            ignoreRecord: true,
                            modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                        )
                        ->validationMessages(['unique' => 'Kelompok usia dengan umur tersebut sudah digunakan.']),
                    Toggle::make('is_active')
                        ->label('Status aktif')
                        ->default(true),
                    TextInput::make('code')
                        ->label('Kode Kelompok Usia')
                        ->placeholder('Contoh: usia_12_123456')
                        ->helperText('Kode otomatis dari nama dengan suffix angka acak 6 digit dan tidak dapat diubah manual.')
                        ->readOnly()
                        ->required()
                        ->alphaDash()
                        ->maxLength(20)
                        ->scopedUnique(
                            AgeClass::class,
                            'code',
                            ignoreRecord: true,
                            modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                        )
                        ->validationMessages(['unique' => 'Kode kelompok usia sudah digunakan.']),
                ]),
        ]);
    }

    public static function codeFromName(?string $name): string
    {
        return Str::slug($name ?? '', '_');
    }

    public static function generateCode(?string $name): string
    {
        return app(NameCodeGenerator::class)->generate(
            AgeClass::class,
            $name,
            auth()->user()?->tenant_id,
            'code',
            20,
        );
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('code')->label('Kode')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('age')->label('Usia')->formatStateUsing(fn (int $state): string => $state . ' tahun')->sortable(),
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAgeClasses::route('/'),
        ];
    }
}
