<?php

namespace App\Filament\Platform\Resources\TenantSubscriptions;

use App\Enums\PlanChangeTiming;
use App\Filament\Platform\Concerns\OnlyInSaasMode;
use App\Filament\Platform\Resources\PlatformResource;
use App\Filament\Platform\Resources\TenantSubscriptions\Pages\ListTenantSubscriptions;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\SubscriptionService;
use App\Support\RupiahFormatter;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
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
                TextColumn::make('subscription.month_count')->label('Siklus')->suffix(' bulan')->placeholder('-'),
                TextColumn::make('subscription.active_until')->label('Aktif sampai')->date('d M Y')->placeholder('-'),
                TextColumn::make('subscription.trial_ends_on')->label('Trial sampai')->date('d M Y')->placeholder('-'),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('subscription.plan'))
            ->defaultSort('name')
            ->deferFilters(false)
            ->filtersLayout(FiltersLayout::Hidden)
            ->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->filters(self::filters())
            ->recordActions([
                self::assignAction(),
                self::changePlanAction(),
                self::extendAction(),
            ]);
    }

    /** @return array<int, SelectFilter | Filter> */
    private static function filters(): array
    {
        return [
            SelectFilter::make('plan_id')->label('Paket')
                ->placeholder('Semua paket')
                ->options(fn (): array => SubscriptionPlan::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    $data['value'] ?? null,
                    fn (Builder $query, string $planId): Builder => $query->whereHas('subscription', fn (Builder $query): Builder => $query->where('plan_id', $planId)),
                )),
            SelectFilter::make('month_count')->label('Siklus')
                ->placeholder('Semua siklus')
                ->options(fn (): array => TenantSubscription::query()->distinct()->orderBy('month_count')->pluck('month_count')
                    ->mapWithKeys(fn (int $months): array => [$months => "{$months} bulan"])
                    ->all())
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    $data['value'] ?? null,
                    fn (Builder $query, string $months): Builder => $query->whereHas('subscription', fn (Builder $query): Builder => $query->where('month_count', (int) $months)),
                )),
            Filter::make('active_until')
                ->columnSpan(['md' => 2])
                ->columns(2)
                ->schema([
                    DatePicker::make('from')->label('Aktif sampai, dari'),
                    DatePicker::make('until')->label('Sampai tanggal'),
                ])
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    filled($data['from'] ?? null) || filled($data['until'] ?? null),
                    fn (Builder $query): Builder => $query->whereHas('subscription', fn (Builder $query): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('active_until', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('active_until', '<=', $date))),
                ))
                ->indicateUsing(fn (array $data): array => array_values(array_filter([
                    filled($data['from'] ?? null) ? 'Aktif sampai, dari ' . $data['from'] : null,
                    filled($data['until'] ?? null) ? 'Sampai ' . $data['until'] : null,
                ]))),
        ];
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
                ...self::planFields(),
                DatePicker::make('active_until')
                    ->label('Masa aktif gratis sampai (opsional)')
                    ->helperText('Kosongkan bila SSB harus membayar dulu: invoice terbit sekarang dan dashboard terkunci sampai dibayar.')
                    ->minDate(fn (): string => app(SubscriptionService::class)->today()->toDateString()),
            ])
            ->action(function (Tenant $record, array $data): void {
                try {
                    app(SubscriptionService::class)->assign(
                        $record,
                        SubscriptionPlan::query()->findOrFail($data['plan_id']),
                        (int) $data['month_count'],
                        filled($data['active_until'] ?? null) ? CarbonImmutable::parse($data['active_until']) : null,
                        auth('platform')->user(),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()->title('Paket tidak dapat diberikan.')->body($exception->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Paket diberikan.')->success()->send();
            });
    }

    private static function changePlanAction(): Action
    {
        return Action::make('changePlan')
            ->label('Ganti paket')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->visible(fn (Tenant $record): bool => static::canViewAny() && $record->subscription !== null)
            ->modalHeading(fn (Tenant $record): string => 'Ganti paket: ' . $record->name)
            ->modalDescription('Upgrade bisa langsung (tagihan diterbitkan; setelah dibayar, sisa hari paket lama hangus) atau dijadwalkan ke tagihan berikutnya. Turun paket selalu berlaku mulai tagihan berikutnya.')
            ->schema([
                ...self::planFields(),
                Radio::make('timing')
                    ->label('Kapan berlaku')
                    ->options(PlanChangeTiming::class)
                    ->default(PlanChangeTiming::Immediately->value)
                    ->required()
                    ->visible(fn (Get $get, Tenant $record): bool => self::isUpgrade($record, $get('plan_id'))),
            ])
            ->action(function (Tenant $record, array $data): void {
                try {
                    $invoice = app(SubscriptionService::class)->changePlan(
                        $record->subscription,
                        SubscriptionPlan::query()->findOrFail($data['plan_id']),
                        (int) $data['month_count'],
                        auth('platform')->user(),
                        PlanChangeTiming::fromState($data['timing'] ?? null),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()->title('Paket tidak dapat diganti.')->body($exception->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title($invoice === null ? 'Perubahan paket dijadwalkan.' : 'Tagihan upgrade diterbitkan.')->success()->send();
            });
    }

    /** Only a plan pricier per month than the running one can start right away. */
    private static function isUpgrade(Tenant $record, mixed $planId): bool
    {
        $current = $record->subscription?->plan;
        $chosen = filled($planId) ? SubscriptionPlan::query()->whereKey($planId)->first() : null;

        return $current !== null && $chosen !== null && $chosen->isPricierThan($current);
    }

    /** @return array<int, Select> */
    private static function planFields(): array
    {
        return [
            Select::make('plan_id')
                ->label('Paket')
                ->options(fn (): array => SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set): mixed => $set('month_count', null)),
            Select::make('month_count')
                ->label('Siklus')
                ->options(fn (Get $get): array => self::cycleOptions($get('plan_id')))
                ->required(),
        ];
    }

    /** A plan without cycles can still be given free of charge, month by month. */
    private static function cycleOptions(?string $planId): array
    {
        $plan = $planId === null ? null : SubscriptionPlan::query()->find($planId);

        if ($plan === null) {
            return [];
        }

        if ($plan->cycles === []) {
            return [1 => '1 bulan'];
        }

        return collect($plan->priceList())
            ->map(fn (int $price, int $months): string => "{$months} bulan, " . RupiahFormatter::format($price))
            ->all();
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
                try {
                    app(SubscriptionService::class)->extend(
                        $record->subscription,
                        CarbonImmutable::parse($data['active_until']),
                        auth('platform')->user(),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()->title('Masa aktif tidak dapat diperpanjang.')->body($exception->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Masa aktif diperpanjang.')->success()->send();
            });
    }
}
