<?php

namespace App\Filament\Platform\Resources\TenantSubscriptions;

use App\Enums\BillingCycle;
use App\Filament\Platform\Concerns\OnlyInSaasMode;
use App\Filament\Platform\Resources\PlatformResource;
use App\Filament\Platform\Resources\TenantSubscriptions\Pages\ListTenantSubscriptions;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\SubscriptionService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Lists every SSB with its subscription, including the ones that have none yet. */
class TenantSubscriptionResource extends PlatformResource
{
    use OnlyInSaasMode;

    protected static ?string $slug = 'tenant-subscriptions';

    protected static ?string $model = Tenant::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string | UnitEnum | null $navigationGroup = 'Langganan SaaS';

    protected static ?string $navigationLabel = 'Langganan SSB';

    protected static ?string $modelLabel = 'Langganan SSB';

    protected static ?string $pluralModelLabel = 'Langganan SSB';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('SSB')->searchable()->sortable(),
                TextColumn::make('subscription.plan.name')->label('Paket')->placeholder('Belum diberi paket'),
                TextColumn::make('subscription.billing_cycle')->label('Siklus')->placeholder('-'),
                TextColumn::make('subscription.active_until')->label('Aktif sampai')->date('d M Y')->placeholder('-'),
                TextColumn::make('subscription.trial_ends_on')->label('Trial sampai')->date('d M Y')->placeholder('-'),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('subscription.plan'))
            ->defaultSort('name')
            ->recordActions([
                self::assignAction(),
                self::extendAction(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTenantSubscriptions::route('/')];
    }

    private static function assignAction(): Action
    {
        return Action::make('assign')
            ->label('Beri paket')
            ->icon(Heroicon::OutlinedPlusCircle)
            ->visible(fn (Tenant $record): bool => static::canViewAny() && $record->subscription === null)
            ->modalHeading(fn (Tenant $record): string => 'Beri paket: ' . $record->name)
            ->schema([
                Select::make('plan_id')
                    ->label('Paket')
                    ->options(fn (): array => SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                    ->required(),
                Select::make('billing_cycle')
                    ->label('Siklus')
                    ->options(BillingCycle::class)
                    ->default(BillingCycle::Monthly->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live(),
                TextInput::make('month_count')
                    ->label('Jumlah bulan')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(BillingCycle::MAX_MONTH_COUNT)
                    ->default(1)
                    ->required()
                    ->visible(fn (Get $get): bool => self::isMonthly($get('billing_cycle'))),
                DatePicker::make('active_until')
                    ->label('Masa aktif gratis sampai (opsional)')
                    ->helperText('Kosongkan bila SSB harus membayar dulu: invoice terbit sekarang dan dashboard terkunci sampai dibayar.')
                    ->minDate(fn (): string => app(SubscriptionService::class)->today()->toDateString()),
            ])
            ->action(function (Tenant $record, array $data): void {
                app(SubscriptionService::class)->assign(
                    $record,
                    SubscriptionPlan::query()->findOrFail($data['plan_id']),
                    $data['billing_cycle'] instanceof BillingCycle ? $data['billing_cycle'] : BillingCycle::from($data['billing_cycle']),
                    (int) ($data['month_count'] ?? 1),
                    filled($data['active_until'] ?? null) ? CarbonImmutable::parse($data['active_until']) : null,
                    auth('platform')->user(),
                );

                Notification::make()->title('Paket diberikan.')->success()->send();
            });
    }

    private static function extendAction(): Action
    {
        return Action::make('extend')
            ->label('Perpanjang')
            ->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (Tenant $record): bool => static::canViewAny() && $record->subscription !== null)
            ->modalHeading(fn (Tenant $record): string => 'Perpanjang: ' . $record->name)
            ->schema([
                DatePicker::make('active_until')
                    ->label('Aktif sampai')
                    ->helperText('Harus setelah akhir masa aktif sekarang. Tidak membuat tagihan.')
                    ->required()
                    ->minDate(fn (): string => app(SubscriptionService::class)->today()->toDateString()),
            ])
            ->action(function (Tenant $record, array $data): void {
                app(SubscriptionService::class)->extend(
                    $record->subscription,
                    CarbonImmutable::parse($data['active_until']),
                    auth('platform')->user(),
                );

                Notification::make()->title('Masa aktif diperpanjang.')->success()->send();
            });
    }

    private static function isMonthly(mixed $cycle): bool
    {
        return ($cycle instanceof BillingCycle ? $cycle : BillingCycle::tryFrom((string) $cycle)) === BillingCycle::Monthly;
    }
}
