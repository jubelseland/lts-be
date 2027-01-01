<?php

namespace App\Filament\Platform\Resources\SubscriptionPlans;

use App\Enums\SubscriptionFeature;
use App\Filament\Platform\Concerns\OnlyInSaasMode;
use App\Filament\Platform\Resources\PlatformResource;
use App\Filament\Platform\Resources\SubscriptionPlans\Pages\ManageSubscriptionPlans;
use App\Models\SubscriptionPlan;
use App\Support\RupiahFormatter;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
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
                    Toggle::make('is_featured')
                        ->label('Paket rekomendasi')
                        ->helperText('Ditonjolkan di kartu paket. Hanya satu paket.')
                        ->default(false),
                ])
                ->columns(2)
                ->columnSpanFull(),
            Section::make('Siklus langganan')
                ->description('Tiap baris adalah satu pilihan bayar untuk SSB: lama siklus dan harga sekali tagih.')
                ->schema([static::cycleRepeater()])
                ->columnSpanFull(),
            Section::make('Modul')
                ->description('Perubahan checklist langsung berlaku untuk semua SSB yang memakai paket ini.')
                ->schema([
                    CheckboxList::make('features')
                        ->hiddenLabel()
                        ->options(collect(SubscriptionFeature::offered())
                            ->mapWithKeys(fn (SubscriptionFeature $feature): array => [$feature->value => $feature->getLabel()])
                            ->all())
                        ->descriptions(collect(SubscriptionFeature::offered())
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
                TextColumn::make('cycle_prices')
                    ->label('Siklus dan harga')
                    ->state(fn (SubscriptionPlan $record): array => collect($record->priceList())
                        ->map(fn (int $price, int $months): string => "{$months} bulan: " . RupiahFormatter::format($price))
                        ->values()
                        ->all())
                    ->listWithLineBreaks()
                    ->placeholder('Belum ada siklus'),
                TextColumn::make('trial_days')->label('Trial')->suffix(' hari'),
                TextColumn::make('features')
                    ->label('Jumlah modul')
                    ->state(fn (SubscriptionPlan $record): int => count($record->features)),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                IconColumn::make('is_public')->label('Di pendaftaran')->boolean(),
                IconColumn::make('is_featured')->label('Rekomendasi')->boolean(),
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

    private static function cycleRepeater(): Repeater
    {
        return Repeater::make('cycles')
            ->hiddenLabel()
            ->schema([
                TextInput::make('months')
                    ->label('Lama siklus')
                    ->suffix('bulan')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(SubscriptionPlan::MAX_CYCLE_MONTHS)
                    ->distinct()
                    ->required(),
                TextInput::make('price')
                    ->label('Harga per siklus')
                    ->prefix('Rp')
                    // A number input cannot show thousand separators, so this stays a text input.
                    ->integer()
                    ->type('text')
                    ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
                    ->stripCharacters('.')
                    ->minValue(fn (Get $get): int => $get('../../is_public') ? 1 : 0)
                    ->maxValue(1_000_000_000)
                    ->required(),
            ])
            ->columns(2)
            ->default([])
            ->reorderable(false)
            ->addActionLabel('Tambah siklus')
            ->required(fn (Get $get): bool => (bool) $get('is_public'))
            ->rule(fn (?SubscriptionPlan $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                $kept = collect($value)->pluck('months')->map(fn (mixed $months): int => (int) $months);
                $missing = collect($record?->monthsInUse() ?? [])->intersect($record?->cycleMonths() ?? [])->diff($kept);

                if ($missing->isNotEmpty()) {
                    $fail('Siklus ' . $missing->implode(', ') . ' bulan masih dipakai SSB. Pindahkan SSB itu ke siklus lain dulu.');
                }
            });
    }
}
