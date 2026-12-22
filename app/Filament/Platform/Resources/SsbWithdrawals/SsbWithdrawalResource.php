<?php

namespace App\Filament\Platform\Resources\SsbWithdrawals;

use App\Exceptions\ApiException;
use App\Filament\Platform\Resources\PlatformResource;
use App\Filament\Platform\Resources\SsbWithdrawals\Pages\ListSsbWithdrawals;
use App\Models\PlatformUser;
use App\Models\SsbWithdrawal;
use App\Models\Tenant;
use App\Services\SsbWithdrawalService;
use App\Support\ImageStorage;
use App\Support\RupiahFormatter;
use App\Support\SubmittedPeriodFilters;
use App\Support\TenantTimezone;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use UnitEnum;

class SsbWithdrawalResource extends PlatformResource
{
    protected static ?string $slug = 'ssb-withdrawals';

    protected static ?string $model = SsbWithdrawal::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string | UnitEnum | null $navigationGroup = 'Dompet & Transaksi';

    protected static ?string $navigationLabel = 'Penarikan Dana SSB';

    protected static ?string $modelLabel = 'penarikan dana';

    protected static ?string $pluralModelLabel = 'penarikan dana';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Saldo sudah ditahan dari dompet saat penarikan diajukan, baik oleh SSB maupun otomatis oleh sistem. Transfer ke rekening tujuan lalu tandai sudah ditransfer dengan bukti, atau tolak untuk mengembalikan saldo.')
            ->columns([
                TextColumn::make('created_at')->label('Diajukan')->dateTime('d M Y H:i')->timezone(TenantTimezone::DEFAULT)->sortable(),
                TextColumn::make('tenant.name')->label('SSB')->searchable(),
                TextColumn::make('amount')->label('Nominal')
                    ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))
                    ->sortable()
                    ->summarize(Sum::make('sum')
                        ->label('Menunggu transfer')
                        ->query(fn (QueryBuilder $query): QueryBuilder => $query->where('status', SsbWithdrawal::STATUS_REQUESTED))
                        ->formatStateUsing(fn (mixed $state): string => RupiahFormatter::format((int) $state))),
                TextColumn::make('bank_name')->label('Rekening tujuan')
                    ->description(fn (SsbWithdrawal $record): string => $record->account_holder_name . ' · ' . $record->account_number)
                    ->copyable()
                    ->copyableState(fn (SsbWithdrawal $record): string => $record->account_number),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        SsbWithdrawal::STATUS_REQUESTED => 'Menunggu transfer',
                        SsbWithdrawal::STATUS_PAID => 'Sudah ditransfer',
                        SsbWithdrawal::STATUS_REJECTED => 'Ditolak',
                        default => 'Dibatalkan',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        SsbWithdrawal::STATUS_PAID => 'success',
                        SsbWithdrawal::STATUS_REQUESTED => 'warning',
                        SsbWithdrawal::STATUS_REJECTED => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('source')->label('Sumber')->badge()
                    ->formatStateUsing(fn (string $state): string => SsbWithdrawal::sourceLabel($state))
                    ->color(fn (string $state): string => $state === SsbWithdrawal::SOURCE_AUTO ? 'info' : 'gray'),
                TextColumn::make('paid_at')->label('Ditransfer')->dateTime('d M Y H:i')->timezone(TenantTimezone::DEFAULT)->placeholder('—'),
                TextColumn::make('notes')->label('Catatan')->placeholder('—')->wrap()->toggleable(),
                TextColumn::make('rejection_reason')->label('Alasan penolakan')->placeholder('—')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->deferFilters(false)
            ->filtersLayout(FiltersLayout::Hidden)
            ->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 5])
            ->filters([
                SelectFilter::make('tenant_id')->label('SSB')
                    ->placeholder('Semua SSB')
                    ->options(fn (): array => Tenant::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('source')->label('Sumber')
                    ->placeholder('Manual dan otomatis')
                    ->options([
                        SsbWithdrawal::SOURCE_MANUAL => SsbWithdrawal::sourceLabel(SsbWithdrawal::SOURCE_MANUAL),
                        SsbWithdrawal::SOURCE_AUTO => SsbWithdrawal::sourceLabel(SsbWithdrawal::SOURCE_AUTO),
                    ]),
                ...SubmittedPeriodFilters::make(),
            ])
            ->recordActions([
                Action::make('viewProof')
                    ->label('Bukti transfer')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->url(fn (SsbWithdrawal $record): string => route('platform.ssb-withdrawal-proofs.download', ['withdrawal' => $record, 'inline' => 1]))
                    ->openUrlInNewTab()
                    ->visible(fn (SsbWithdrawal $record): bool => filled($record->transfer_proof_path)),
                Action::make('markPaid')
                    ->label('Tandai ditransfer')
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->modalHeading('Konfirmasi transfer ke SSB')
                    ->modalDescription(fn (SsbWithdrawal $record): string => 'Transfer ' . RupiahFormatter::format($record->amount) . ' ke ' . $record->bank_name . ' ' . $record->account_number . ' a.n. ' . $record->account_holder_name . ', lalu unggah bukti transfer.')
                    ->schema([
                        FileUpload::make('proof')->label('Bukti transfer')->image()
                            ->helperText('Foto atau tangkapan layar JPG, PNG, atau WebP, maksimal ' . ImageStorage::MAX_SIZE_KB / 1024 . ' MB (PDF tidak didukung). Pastikan nominal, tanggal, dan rekening tujuan terbaca.')
                            ->storeFiles(false)
                            ->maxSize(ImageStorage::MAX_SIZE_KB)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->required(),
                        Textarea::make('notes')->label('Catatan (opsional)')->maxLength(1000)->rows(3),
                    ])
                    ->visible(fn (SsbWithdrawal $record): bool => $record->isRequested())
                    ->action(fn (array $data, SsbWithdrawal $record) => static::guarded(function () use ($data, $record): void {
                        $proof = Arr::first(Arr::wrap($data['proof']));

                        if (! $proof instanceof UploadedFile) {
                            throw new ApiException('TRANSFER_PROOF_INVALID', 'Bukti transfer wajib diunggah.', 422);
                        }

                        app(SsbWithdrawalService::class)->markPaid(
                            static::reviewer(),
                            $record,
                            $proof,
                            $data['notes'] ?? null,
                        );
                        Notification::make()->success()->title('Penarikan ditandai sudah ditransfer')->send();
                    })),
                Action::make('reject')
                    ->label('Tolak')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->modalHeading('Tolak penarikan dana')
                    ->modalDescription('Saldo yang ditahan akan dikembalikan ke dompet SSB.')
                    ->schema([
                        Textarea::make('reason')->label('Alasan penolakan')->required()->maxLength(1000)->rows(3),
                    ])
                    ->visible(fn (SsbWithdrawal $record): bool => $record->isRequested())
                    ->action(fn (array $data, SsbWithdrawal $record) => static::guarded(function () use ($data, $record): void {
                        app(SsbWithdrawalService::class)->reject(static::reviewer(), $record, (string) $data['reason']);
                        Notification::make()->success()->title('Penarikan ditolak')->body('Saldo dikembalikan ke dompet SSB.')->send();
                    })),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada penarikan dana');
    }

    /** @return Builder<SsbWithdrawal> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('tenant:id,name')
            ->orderByRaw("CASE WHEN status = 'requested' THEN 0 ELSE 1 END");
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = static::getEloquentQuery()->where('status', SsbWithdrawal::STATUS_REQUESTED)->count();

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
        return ['index' => ListSsbWithdrawals::route('/')];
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
            Notification::make()->danger()->title('Tidak dapat memproses penarikan')->body($exception->getMessage())->send();
        }
    }
}
