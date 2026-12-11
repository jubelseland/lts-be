<?php

namespace App\Filament\App\Pages;

use App\Enums\PlatformQrisUsage;
use App\Enums\SubscriptionInvoiceStatus;
use App\Exceptions\ApiException;
use App\Models\PlatformQris;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\DeploymentModePolicy;
use App\Services\SubscriptionPaymentService;
use App\Support\ImageStorage;
use App\Support\RupiahFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * The SSB's own plan, open bill and payment history. Amounts and payment are for SSB admins only;
 * other staff see which plan is running.
 */
class Subscription extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'paket';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string | UnitEnum | null $navigationGroup = 'Akun & Akses';

    protected static ?string $navigationLabel = 'Paket';

    protected static ?string $title = 'Paket Langganan';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.app.pages.subscription';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return app(DeploymentModePolicy::class)->subscriptionBillingEnabled()
            && $user instanceof User
            && $user->is_active
            && $user->tenant_id !== null;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && static::isAdmin();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => SubscriptionInvoice::query()
                ->where('tenant_id', static::tenantId())
                ->when(! static::isAdmin(), fn (Builder $query): Builder => $query->whereRaw('1 = 0'))
                ->with('latestProof'))
            ->heading('Riwayat tagihan')
            ->columns([
                TextColumn::make('number')->label('Nomor'),
                TextColumn::make('plan_name')->label('Paket'),
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('total_amount')->label('Total')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextColumn::make('due_on')->label('Jatuh tempo')->date('d M Y'),
                TextColumn::make('period_ends_on')->label('Aktif sampai')->date('d M Y')->placeholder('-'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->recordActions([
                Action::make('pdf')
                    ->label('PDF')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->url(fn (SubscriptionInvoice $record): string => route('app.subscription-invoices.pdf', $record))
                    ->openUrlInNewTab(),
                Action::make('viewProof')
                    ->label('Bukti')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->url(fn (SubscriptionInvoice $record): ?string => $record->latestProof === null
                        ? null
                        : route('app.subscription-proofs.download', ['proof' => $record->latestProof, 'inline' => 1]))
                    ->openUrlInNewTab()
                    ->visible(fn (SubscriptionInvoice $record): bool => $record->latestProof !== null),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada tagihan');
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('uploadProof')
                ->label('Unggah bukti bayar')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn (): bool => static::isAdmin()
                    && $this->unsettledInvoice()?->status === SubscriptionInvoiceStatus::Open
                    && PlatformQris::activeFor(PlatformQrisUsage::Subscription) !== null)
                ->modalHeading('Unggah bukti pembayaran')
                ->schema([
                    FileUpload::make('proof_file')
                        ->label('Foto bukti pembayaran')
                        ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                        ->maxSize(ImageStorage::MAX_SIZE_KB)
                        ->helperText(ImageStorage::uploadHelperText())
                        ->storeFiles(false)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $user = Filament::auth()->user();
                    $invoice = $this->unsettledInvoice();

                    abort_unless($user instanceof User && $invoice !== null, 403);

                    try {
                        app(SubscriptionPaymentService::class)->submit($user, $invoice, $data['proof_file']);
                    } catch (ValidationException | ApiException $exception) {
                        Notification::make()->danger()->title('Bukti tidak dapat dikirim')->body($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('Bukti pembayaran terkirim')->body('Platform akan memeriksa pembayaran Anda.')->send();
                }),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $isAdmin = static::isAdmin();
        $invoice = $isAdmin ? $this->unsettledInvoice() : null;
        $lastProof = $invoice?->latestProof()->first();

        return [
            'subscription' => TenantSubscription::query()->with('plan')->where('tenant_id', static::tenantId())->first(),
            'isAdmin' => $isAdmin,
            'invoice' => $invoice,
            'qris' => $invoice?->status === SubscriptionInvoiceStatus::Open
                ? PlatformQris::activeFor(PlatformQrisUsage::Subscription)
                : null,
            'rejectionReason' => $lastProof?->status === SubscriptionPaymentProof::STATUS_REJECTED ? $lastProof->rejection_reason : null,
        ];
    }

    protected function unsettledInvoice(): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::query()->unsettled()->where('tenant_id', static::tenantId())->first();
    }

    protected static function tenantId(): ?string
    {
        return Filament::auth()->user()?->tenant_id;
    }

    protected static function isAdmin(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->hasRole('admin');
    }
}
