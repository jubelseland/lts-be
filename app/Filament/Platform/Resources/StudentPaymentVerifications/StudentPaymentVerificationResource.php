<?php

namespace App\Filament\Platform\Resources\StudentPaymentVerifications;

use App\Exceptions\ApiException;
use App\Filament\Platform\Resources\PlatformResource;
use App\Filament\Platform\Resources\StudentPaymentVerifications\Pages\ListStudentPaymentVerifications;
use App\Models\FinancePaymentAttempt;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Services\StudentBillPaymentVerifier;
use App\Support\BasisPointFormatter;
use App\Support\RupiahFormatter;
use App\Support\SubmittedPeriodFilters;
use App\Support\TenantTimezone;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use UnitEnum;

class StudentPaymentVerificationResource extends PlatformResource
{
    protected static ?string $slug = 'student-payment-verifications';

    protected static ?string $model = FinancePaymentAttempt::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static string | UnitEnum | null $navigationGroup = 'Dompet & Pembayaran';

    protected static ?string $navigationLabel = 'Verifikasi Pembayaran Siswa';

    protected static ?string $modelLabel = 'pembayaran siswa';

    protected static ?string $pluralModelLabel = 'pembayaran siswa';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Bukti pembayaran QRIS siswa untuk tagihan SSB. Setelah disetujui, tagihan menjadi terbayar dan dana bersih masuk ke dompet SSB.')
            ->columns([
                TextColumn::make('created_at')->label('Diajukan')->dateTime('d M Y H:i')->timezone(TenantTimezone::DEFAULT)->sortable(),
                TextColumn::make('tenant.name')->label('SSB')->searchable(),
                TextColumn::make('financeBill.student.name')->label('Siswa')->searchable(),
                TextColumn::make('financeBill.invoice_number')->label('Tagihan')->searchable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Perlu diverifikasi',
                        'paid' => 'Disetujui',
                        'failed' => 'Ditolak',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'paid' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('gross_amount')->label('Total dibayar siswa')
                    ->state(fn (FinancePaymentAttempt $record): string => RupiahFormatter::format($record->grossAmount())),
                TextColumn::make('amount')->label('Nominal tagihan')
                    ->formatStateUsing(fn (mixed $state): string => RupiahFormatter::format((int) round((float) $state))),
                TextColumn::make('mdr_amount')->label('MDR QRIS')
                    ->formatStateUsing(fn (int $state, FinancePaymentAttempt $record): string => RupiahFormatter::format($state)
                        . ($record->mdr_basis_points !== null ? ' (' . BasisPointFormatter::format($record->mdr_basis_points) . ')' : ''))
                    ->summarize(static::paidSum('Total MDR')),
                TextColumn::make('platform_fee_amount')->label('Fee platform')
                    ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))
                    ->summarize(static::paidSum('Total fee platform')),
                TextColumn::make('net_amount')->label('Masuk dompet SSB')
                    ->state(fn (FinancePaymentAttempt $record): string => RupiahFormatter::format($record->netReceivedAmount())),
                TextColumn::make('rejection_reason')->label('Alasan penolakan')->placeholder('—')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->deferFilters(false)
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->filters([
                SelectFilter::make('tenant_id')->label('SSB')
                    ->placeholder('Semua SSB')
                    ->options(fn (): array => Tenant::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                ...SubmittedPeriodFilters::make(),
            ])
            ->recordActions([
                Action::make('viewProof')
                    ->label('Lihat bukti')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->url(fn (FinancePaymentAttempt $record): string => route('platform.finance-payment-proofs.download', ['attempt' => $record, 'inline' => 1]))
                    ->openUrlInNewTab()
                    ->visible(fn (FinancePaymentAttempt $record): bool => filled($record->proof_path)),
                Action::make('approve')
                    ->label('Setujui')
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->requiresConfirmation()
                    ->modalHeading('Setujui pembayaran siswa?')
                    ->modalDescription('Tagihan akan ditandai terbayar dan dana bersih dicatat ke dompet SSB. Tindakan ini tidak dapat dibatalkan.')
                    ->visible(fn (FinancePaymentAttempt $record): bool => $record->status === 'pending')
                    ->action(fn (FinancePaymentAttempt $record) => static::guarded(function () use ($record): void {
                        app(StudentBillPaymentVerifier::class)->approve($record, static::reviewer());
                        Notification::make()->success()->title('Pembayaran disetujui')->body('Tagihan diperbarui dan dompet SSB bertambah.')->send();
                    })),
                Action::make('reject')
                    ->label('Tolak')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->modalHeading('Tolak bukti pembayaran')
                    ->schema([
                        Textarea::make('reason')->label('Alasan penolakan')->required()->maxLength(1000)->rows(3),
                    ])
                    ->visible(fn (FinancePaymentAttempt $record): bool => $record->status === 'pending')
                    ->action(fn (array $data, FinancePaymentAttempt $record) => static::guarded(function () use ($data, $record): void {
                        app(StudentBillPaymentVerifier::class)->reject($record, static::reviewer(), (string) $data['reason']);
                        Notification::make()->success()->title('Bukti pembayaran ditolak')->body('Siswa dapat mengunggah bukti baru.')->send();
                    })),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada pembayaran siswa');
    }

    /** @return Builder<FinancePaymentAttempt> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('provider', FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS)
            ->with(['tenant:id,name', 'financeBill:id,student_id,invoice_number,title,status', 'financeBill.student:id,name'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END");
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = static::getEloquentQuery()->where('status', 'pending')->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string | array | null
    {
        return 'warning';
    }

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

    public static function getPages(): array
    {
        return ['index' => ListStudentPaymentVerifications::route('/')];
    }

    protected static function reviewer(): PlatformUser
    {
        $user = Filament::auth()->user();

        abort_unless($user instanceof PlatformUser && $user->is_active, 403);

        return $user;
    }

    protected static function guarded(Closure $callback): void
    {
        try {
            $callback();
        } catch (ApiException $exception) {
            Notification::make()->danger()->title('Tidak dapat memproses pembayaran')->body($exception->getMessage())->send();
        }
    }

    protected static function paidSum(string $label): Sum
    {
        return Sum::make('sum')
            ->label($label)
            ->query(fn (QueryBuilder $query): QueryBuilder => $query->where('status', 'paid'))
            ->formatStateUsing(fn (mixed $state): string => RupiahFormatter::format((int) $state));
    }
}
