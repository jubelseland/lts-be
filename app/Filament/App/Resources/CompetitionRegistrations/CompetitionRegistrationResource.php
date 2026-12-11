<?php

namespace App\Filament\App\Resources\CompetitionRegistrations;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionInvoiceStatus;
use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Filament\App\Resources\TenantResource;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Models\CompetitionQris;
use App\Models\LtsZone;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\CompetitionFinanceService;
use App\Services\CompetitionPaymentFeeQuoter;
use App\Services\CompetitionPaymentProofService;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class CompetitionRegistrationResource extends TenantResource
{
    protected static ?string $model = CompetitionEntry::class;

    protected static ?string $slug = 'pendaftaran-kompetisi';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Riwayat Pendaftaran';

    protected static ?string $modelLabel = 'pendaftaran kompetisi';

    protected static ?string $pluralModelLabel = 'riwayat pendaftaran';

    protected static string $viewPermission = 'tournament.view';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('competition_id')
                ->label('Kompetisi')
                ->options(function (): array {
                    $tenantId = auth()->user()?->tenant_id;
                    $tenant = $tenantId !== null ? Tenant::query()->find($tenantId) : null;
                    $resolvedZone = $tenant?->resolvedZone();

                    return Competition::query()
                        ->where('status', 'registration')
                        ->where(function (Builder $zoneQuery) use ($resolvedZone): void {
                            $zoneQuery->whereNull('lts_zone_id');

                            if ($resolvedZone instanceof LtsZone) {
                                $zoneQuery->orWhere('lts_zone_id', $resolvedZone->getKey());
                            }
                        })
                        ->orderBy('starts_on')
                        ->pluck('name', 'id')
                        ->all();
                })
                ->helperText('Hanya menampilkan kompetisi terbuka dan kompetisi yang sesuai dengan zona wilayah SSB Anda.')
                ->required()
                ->live()
                ->searchable()
                ->afterStateUpdated(fn (Set $set): mixed => [$set('competition_category_id', null), $set('tournament_team_id', null)]),
            Select::make('competition_category_id')
                ->label('Kategori')
                ->options(fn (Get $get): array => CompetitionCategory::query()
                    ->where('competition_id', $get('competition_id'))
                    ->where('is_active', true)
                    ->whereHas('ageGroup', fn (Builder $query): Builder => $query->where('is_active', true))
                    ->orderBy('sort_order')
                    ->with('ageGroup')
                    ->get()
                    ->mapWithKeys(fn (CompetitionCategory $category): array => [$category->getKey() => $category->ageGroup->name])
                    ->all())
                ->required()
                ->searchable()
                ->live()
                ->afterStateUpdated(fn (Set $set): mixed => $set('tournament_team_id', null))
                ->disabled(fn (Get $get): bool => blank($get('competition_id'))),
            Select::make('tournament_team_id')
                ->label('Tim kompetisi')
                ->options(function (Get $get): array {
                    $age = CompetitionCategory::query()
                        ->whereKey($get('competition_category_id'))
                        ->join('competition_age_groups', 'competition_categories.competition_age_group_id', '=', 'competition_age_groups.id')
                        ->value('competition_age_groups.age');

                    if ($age === null) {
                        return [];
                    }

                    return TournamentTeam::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->where(function (Builder $query) use ($age): void {
                            $query
                                ->whereHas('ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('age', $age))
                                ->orWhereHas('squad.ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('age', $age));
                        })
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all();
                })
                ->required()
                ->searchable()
                ->disabled(fn (Get $get): bool => blank($get('competition_category_id')))
                ->helperText('Pilih tim kompetisi tenant. Roster siswa akan diperiksa sesuai syarat kategori.'),
            Textarea::make('notes')
                ->label('Catatan pendaftaran')
                ->rows(3)
                ->maxLength(5000)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category.competition.name')->label('Kompetisi')->searchable()->sortable()->wrap(),
                TextColumn::make('category.name')->label('Kategori')->searchable()->sortable(),
                TextColumn::make('tournamentTeam.name')->label('Nama tim')->searchable()->sortable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (CompetitionEntryStatus $state): string => $state->getLabel())
                    ->color(fn (CompetitionEntryStatus $state): string => $state->getColor()),
                TextColumn::make('invoice.invoice_number')->label('Tagihan')->placeholder('Belum diterbitkan')->searchable(),
                TextColumn::make('invoice.amount')->label('Biaya')->money('IDR')->placeholder('—'),
                TextColumn::make('payment_status')->label('Status tagihan')->badge()
                    ->state(fn (CompetitionEntry $record): string => self::paymentStatusLabel($record))
                    ->color(fn (CompetitionEntry $record): string => self::paymentStatusColor($record)),
                TextColumn::make('submitted_at')->label('Didaftarkan')->dateTime('d M Y H:i')->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['category.competition', 'tournamentTeam', 'invoice.payments'])->whereNotNull('tournament_team_id'))
            ->recordActions([
                Action::make('viewPaymentProof')
                    ->label('Lihat bukti')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->color('gray')
                    ->url(fn (CompetitionEntry $record): ?string => ($payment = self::latestPaymentWithProof($record)) instanceof CompetitionPayment
                        ? route('app.competition-payment-proofs.download', ['payment' => $payment, 'inline' => 1])
                        : null)
                    ->openUrlInNewTab()
                    ->visible(fn (CompetitionEntry $record): bool => self::canRegister()
                        && self::latestPaymentWithProof($record) instanceof CompetitionPayment),
                Action::make('submitPaymentProof')
                    ->label('Kirim bukti pembayaran')
                    ->color('primary')
                    ->modalHeading('Pembayaran & Kirim Bukti Pembayaran')
                    ->modalDescription('Pindai QRIS di bawah lalu unggah bukti pembayaran agar admin LTS dapat memproses pembayaran bersama pendaftaran tim.')
                    ->modalSubmitActionLabel('Kirim bukti')
                    ->schema([
                        Placeholder::make('static_qris_preview')
                            ->hiddenLabel()
                            ->content(function (CompetitionEntry $record): HtmlString {
                                $qris = CompetitionQris::active();
                                $outstanding = $record->invoice instanceof CompetitionInvoice
                                    ? app(CompetitionFinanceService::class)->invoiceSummary($record->invoice)['outstanding']
                                    : (int) ($record->category->registration_fee ?? 0);

                                return new HtmlString(view('filament.components.competition-qris-preview', [
                                    'qris' => $qris,
                                    'photoUrl' => $qris?->photoUrl(),
                                    'amount' => $outstanding,
                                    'breakdown' => $qris instanceof CompetitionQris
                                        ? app(CompetitionPaymentFeeQuoter::class)->tryQuote($outstanding)?->breakdown
                                        : null,
                                ])->render());
                            }),
                        FileUpload::make('proof_file')->label('Bukti pembayaran')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(5120)->storeFiles(false)->required()
                            ->helperText('Foto JPG, PNG, atau WebP. Maksimal 5 MB; foto dikonversi ke WebP saat disimpan.'),
                        DateTimePicker::make('paid_at')->label('Tanggal dan waktu pembayaran')->timezone(fn (): string => TenantTimezone::forUser(Filament::auth()->user()))->default(now())->required(),
                        TextInput::make('reference')->label('Nomor referensi pembayaran')->maxLength(180),
                        Textarea::make('notes')->label('Catatan pembayaran')->rows(2)->maxLength(2000),
                    ])
                    ->visible(fn (CompetitionEntry $record): bool => self::canSubmitPaymentProof($record))
                    ->action(function (CompetitionEntry $record, array $data, CompetitionPaymentProofService $service): void {
                        $user = Filament::auth()->user();
                        $invoice = $record->invoice;
                        $file = $data['proof_file'] ?? null;

                        if (! $user instanceof User || ! $invoice instanceof CompetitionInvoice || ! $file instanceof UploadedFile) {
                            throw ValidationException::withMessages(['proof_file' => 'Pilih bukti pembayaran yang valid.']);
                        }

                        $method = CompetitionQris::active() instanceof CompetitionQris
                            ? CompetitionPaymentMethod::Qris
                            : CompetitionPaymentMethod::BankTransfer;

                        $service->submit(
                            $invoice,
                            $user,
                            $file,
                            (string) $data['paid_at'],
                            $data['reference'] ?? null,
                            $data['notes'] ?? null,
                            $method,
                        );

                        Notification::make()->success()->title('Bukti pembayaran terkirim')
                            ->body('Admin LTS akan memeriksa pembayaran bersama pendaftaran tim.')
                            ->send();
                    }),
            ])
            ->emptyStateHeading('Belum ada riwayat pendaftaran')
            ->emptyStateDescription('Pendaftaran tim yang dikirim melalui menu Kompetisi Tersedia akan tampil di sini.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCompetitionRegistrations::route('/'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNotNull('tournament_team_id');
    }

    private static function canRegister(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && $user->is_active
            && $user->tenant_id !== null
            && ($user->hasRole('admin') || $user->hasPermission('tournament.team.manage'));
    }

    private static function canSubmitPaymentProof(CompetitionEntry $entry): bool
    {
        if (! self::canRegister()
            || ! in_array($entry->status, [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview], true)
            || ! $entry->invoice instanceof CompetitionInvoice
            || $entry->invoice->cancelled_at !== null) {
            return false;
        }

        $summary = app(CompetitionFinanceService::class)->invoiceSummary($entry->invoice);
        $latestPayment = $entry->invoice->payments->sortByDesc('created_at')->first();

        return $summary['outstanding'] > 0
            && ! $entry->invoice->payments->contains(fn (CompetitionPayment $payment): bool => $payment->status === CompetitionPaymentStatus::PendingVerification)
            && (! $latestPayment instanceof CompetitionPayment || $latestPayment->status === CompetitionPaymentStatus::Rejected);
    }

    private static function latestPaymentWithProof(CompetitionEntry $entry): ?CompetitionPayment
    {
        $payment = $entry->invoice?->payments
            ->filter(fn (CompetitionPayment $payment): bool => filled($payment->proof_path))
            ->sortByDesc('created_at')
            ->first();

        return $payment instanceof CompetitionPayment ? $payment : null;
    }

    private static function paymentStatusLabel(CompetitionEntry $entry): string
    {
        $invoice = $entry->invoice;

        if (! $invoice instanceof CompetitionInvoice) {
            return 'Tanpa biaya';
        }

        if ($invoice->cancelled_at !== null) {
            return 'Dibatalkan';
        }

        $summary = app(CompetitionFinanceService::class)->invoiceSummary($invoice);

        if ($summary['status'] === CompetitionInvoiceStatus::Paid->value) {
            return 'Lunas';
        }

        if ($invoice->payments->contains(fn (CompetitionPayment $payment): bool => $payment->status === CompetitionPaymentStatus::PendingVerification)) {
            return 'Menunggu verifikasi';
        }

        $latestPayment = $invoice->payments->sortByDesc('created_at')->first();

        if ($latestPayment instanceof CompetitionPayment && $latestPayment->status === CompetitionPaymentStatus::Rejected) {
            return 'Bukti ditolak';
        }

        return match ($summary['status']) {
            CompetitionInvoiceStatus::PartiallyPaid->value => 'Dibayar sebagian',
            CompetitionInvoiceStatus::Overdue->value => 'Jatuh tempo',
            default => 'Belum dibayar',
        };
    }

    private static function paymentStatusColor(CompetitionEntry $entry): string
    {
        return match (self::paymentStatusLabel($entry)) {
            'Lunas' => 'success',
            'Menunggu verifikasi', 'Dibayar sebagian' => 'warning',
            'Dibatalkan', 'Bukti ditolak', 'Jatuh tempo' => 'danger',
            default => 'gray',
        };
    }
}
