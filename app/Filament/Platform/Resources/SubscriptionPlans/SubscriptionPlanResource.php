<?php

namespace App\Filament\Platform\Resources\SubscriptionPlans;

use App\Enums\SubscriptionFeature;
use App\Filament\Platform\Concerns\OnlyInSaasMode;
use App\Filament\Platform\Resources\PlatformResource;
use App\Filament\Platform\Resources\SubscriptionPlans\Pages\ManageSubscriptionPlans;
use App\Models\SubscriptionPlan;
use App\Support\RupiahFormatter;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class SubscriptionPlanResource extends PlatformResource
{
    use OnlyInSaasMode;

    protected static ?string $slug = 'subscription-plans';

    protected static ?string $model = SubscriptionPlan::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCube;

    protected static string | UnitEnum | null $navigationGroup = 'Langganan SaaS';

    protected static ?string $navigationLabel = 'Paket';

    protected static ?string $modelLabel = 'Paket';

    protected static ?string $pluralModelLabel = 'Paket';

    protected static ?int $navigationSort = 1;

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && $record instanceof SubscriptionPlan && ! $record->isInUse();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Paket')
                ->schema([
                    TextInput::make('name')
                        ->label('Nama paket')
                        ->required()
                        ->maxLength(80)
                        ->unique(ignoreRecord: true),
                    TextInput::make('sort_order')->label('Urutan')->numeric()->integer()->minValue(0)->maxValue(65535)->default(0)->required(),
                    Textarea::make('description')->label('Deskripsi (opsional)')->rows(2)->maxLength(500)->columnSpanFull(),
                    static::priceInput('monthly_price', 'Harga per bulan'),
                    static::priceInput('yearly_price', 'Harga per tahun'),
                    TextInput::make('trial_days')
                        ->label('Lama trial (hari)')
                        ->helperText('0 berarti tanpa trial.')
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->maxValue(365)
                        ->default(0)
                        ->required(),
                    Toggle::make('is_active')->label('Aktif')->default(true),
                    Toggle::make('is_public')->label('Tampil di pendaftaran SSB')->default(false)->live(),
                ])
                ->columns(2)
                ->columnSpanFull(),
            Section::make('Modul')
                ->description('Perubahan checklist langsung berlaku untuk semua SSB yang memakai paket ini.')
                ->schema([
                    CheckboxList::make('features')
                        ->hiddenLabel()
                        ->options(SubscriptionFeature::class)
                        ->descriptions(collect(SubscriptionFeature::cases())
                            ->mapWithKeys(fn (SubscriptionFeature $feature): array => [$feature->value => $feature->getDescription()])
                            ->all())
                        ->bulkToggleable()
                        ->columns(2)
                        ->required(),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama paket')->searchable(),
                TextColumn::make('monthly_price')->label('Per bulan')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextColumn::make('yearly_price')->label('Per tahun')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextColumn::make('trial_days')->label('Trial')->suffix(' hari'),
                TextColumn::make('features')
                    ->label('Jumlah modul')
                    ->state(fn (SubscriptionPlan $record): int => count($record->features)),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                IconColumn::make('is_public')->label('Di pendaftaran')->boolean(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->orderBy('sort_order')->orderBy('name'))
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (SubscriptionPlan $record): bool => static::canDelete($record)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSubscriptionPlans::route('/')];
    }

    private static function priceInput(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->prefix('Rp')
            ->numeric()
            ->integer()
            ->minValue(fn (Get $get): int => $get('is_public') ? 1 : 0)
            ->maxValue(1_000_000_000)
            ->default(0)
            ->required();
    }
}
