<?php

namespace App\Filament\Platform\Resources\SubscriptionInvoices;

use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Filament\Platform\Concerns\OnlyInSaasMode;
use App\Filament\Platform\Resources\PlatformResource;
use App\Filament\Platform\Resources\SubscriptionInvoices\Pages\ListSubscriptionInvoices;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\SubscriptionPaymentService;
use App\Support\RupiahFormatter;
use App\Support\SubmittedPeriodFilters;
use App\Support\TenantTimezone;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class SubscriptionInvoiceResource extends PlatformResource
{
    use OnlyInSaasMode;

    protected static ?string $slug = 'subscription-invoices';

    protected static ?string $model = SubscriptionInvoice::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string | UnitEnum | null $navigationGroup = 'Langganan SaaS';

    protected static ?string $navigationLabel = 'Invoice & Verifikasi';

    protected static ?string $modelLabel = 'Invoice Langganan';

    protected static ?string $pluralModelLabel = 'Invoice Langganan';

    protected static ?int $navigationSort = 3;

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
                TextColumn::make('number')->label('Nomor')->searchable(),
                TextColumn::make('tenant.name')->label('SSB')->searchable(),
                TextColumn::make('plan_name')->label('Paket'),
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('total_amount')->label('Total')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextColumn::make('due_on')->label('Jatuh tempo')->date('d M Y')->sortable(),
                TextColumn::make('latestProof.created_at')->label('Bukti dikirim')->dateTime('d M Y H:i')->timezone(TenantTimezone::DEFAULT)->placeholder('-'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('latestProof.rejection_reason')->label('Alasan penolakan')->placeholder('-')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->deferFilters(false)
            ->filtersLayout(FiltersLayout::Hidden)
            ->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->filters([
                SelectFilter::make('tenant_id')->label('SSB')
                    ->placeholder('Semua SSB')
                    ->options(fn (): array => Tenant::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('plan_id')->label('Paket')
                    ->placeholder('Semua paket')
                    ->options(fn (): array => SubscriptionPlan::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('type')->label('Jenis')
                    ->placeholder('Semua jenis')
                    ->options(SubscriptionInvoiceType::class),
                ...SubmittedPeriodFilters::make(periodLabel: 'Periode terbit', fromLabel: 'Terbit dari'),
            ])
            ->recordActions([
                Action::make('viewProof')
                    ->label('Lihat bukti')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->url(fn (SubscriptionInvoice $record): ?string => $record->latestProof === null
                        ? null
                        : route('platform.subscription-proofs.download', ['proof' => $record->latestProof, 'inline' => 1]))
                    ->openUrlInNewTab()
                    ->visible(fn (SubscriptionInvoice $record): bool => $record->latestProof !== null),
                Action::make('approve')
                    ->label('Setujui')
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->requiresConfirmation()
                    ->modalHeading('Setujui pembayaran langganan?')
                    ->modalDescription('Masa aktif SSB langsung diperbarui. Tindakan ini tidak dapat dibatalkan.')
                    ->visible(fn (SubscriptionInvoice $record): bool => $record->status === SubscriptionInvoiceStatus::PendingVerification)
                    ->action(fn (SubscriptionInvoice $record) => self::review($record, function (SubscriptionPaymentProof $proof): void {
                        app(SubscriptionPaymentService::class)->approve($proof, self::reviewer());
                        Notification::make()->success()->title('Pembayaran disetujui')->send();
                    })),
                Action::make('reject')
                    ->label('Tolak')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->modalHeading('Tolak bukti pembayaran')
                    ->schema([
                        Textarea::make('reason')->label('Alasan penolakan')->required()->maxLength(1000)->rows(3),
                    ])
                    ->visible(fn (SubscriptionInvoice $record): bool => $record->status === SubscriptionInvoiceStatus::PendingVerification)
                    ->action(fn (array $data, SubscriptionInvoice $record) => self::review($record, function (SubscriptionPaymentProof $proof) use ($data): void {
                        app(SubscriptionPaymentService::class)->reject($proof, self::reviewer(), (string) $data['reason']);
                        Notification::make()->success()->title('Bukti pembayaran ditolak')->body('SSB dapat mengunggah bukti baru.')->send();
                    })),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada invoice langganan');
    }

    /** @return Builder<SubscriptionInvoice> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['tenant:id,name', 'latestProof'])
            ->orderByRaw("CASE WHEN status = 'pending_verification' THEN 0 ELSE 1 END");
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = SubscriptionInvoice::query()->where('status', SubscriptionInvoiceStatus::PendingVerification)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string | array | null
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return ['index' => ListSubscriptionInvoices::route('/')];
    }

    private static function reviewer(): PlatformUser
    {
        $user = Filament::auth()->user();

        abort_unless($user instanceof PlatformUser && $user->is_active, 403);

        return $user;
    }

    /** @param Closure(SubscriptionPaymentProof): void $decide */
    private static function review(SubscriptionInvoice $invoice, Closure $decide): void
    {
        $proof = $invoice->proofs()->where('status', SubscriptionPaymentProof::STATUS_PENDING)->first();

        try {
            if ($proof === null) {
                throw ValidationException::withMessages(['proof' => 'Bukti pembayaran ini sudah ditinjau.']);
            }

            $decide($proof);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Tidak dapat memproses pembayaran')->body($exception->getMessage())->send();
        }
    }
}
