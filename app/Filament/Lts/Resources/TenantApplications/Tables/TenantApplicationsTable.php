<?php

namespace App\Filament\Lts\Resources\TenantApplications\Tables;

use App\Actions\TenantApplications\ProvisionTenantAccount;
use App\Actions\TenantApplications\ReviewTenantApplication;
use App\Filament\Lts\Resources\TenantApplications\TenantApplicationResource;
use App\Models\LtsUser;
use App\Models\TenantApplication;
use App\Models\User;
use App\Support\EmailNormalizer;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class TenantApplicationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('academy_name')->label('Nama SSB')->searchable()->sortable()->weight('bold'),
                TextColumn::make('subdomain')->label('Subdomain')->searchable()
                    ->formatStateUsing(fn (string $state): string => $state . '.' . config('tenancy.base_domain')),
                TextColumn::make('contact_name')->label('Narahubung')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable()->copyable(),
                TextColumn::make('phone')->label('WhatsApp')->searchable()->copyable(),
                TextColumn::make('city')->label('Kota / Provinsi')
                    ->state(fn (TenantApplication $record): string => "{$record->city}, {$record->province}")
                    ->searchable(['city', 'province']),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        TenantApplication::STATUS_APPROVED => 'Disetujui',
                        TenantApplication::STATUS_REJECTED => 'Ditolak',
                        default => 'Menunggu',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        TenantApplication::STATUS_APPROVED => 'success',
                        TenantApplication::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('created_at')->label('Diajukan')->dateTime('d M Y, H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options([
                    TenantApplication::STATUS_PENDING => 'Menunggu',
                    TenantApplication::STATUS_APPROVED => 'Disetujui',
                    TenantApplication::STATUS_REJECTED => 'Ditolak',
                ]),
                SelectFilter::make('province')
                    ->label('Provinsi')
                    ->options(fn (): array => TenantApplication::query()
                        ->select('province')
                        ->distinct()
                        ->orderBy('province')
                        ->pluck('province', 'province')
                        ->all()),
                Filter::make('created_at')
                    ->label('Tanggal pengajuan')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->columns(['default' => 1, 'sm' => 2])
                    ->columnSpan(['default' => 'full', 'xl' => 2])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '>=', CarbonImmutable::parse($date)->startOfDay()))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '<', CarbonImmutable::parse($date)->addDay()->startOfDay()))),
            ])
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'xl' => 4])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->recordActions([
                ViewAction::make()->label('Detail'),
                Action::make('createAccount')
                    ->label('Buat akun SSB')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama admin SSB')
                            ->default(fn (TenantApplication $record): string => $record->contact_name)
                            ->required()
                            ->maxLength(150),
                        TextInput::make('email')
                            ->label('Email akun admin')
                            ->email()
                            ->default(fn (TenantApplication $record): string => $record->email)
                            ->required()
                            ->maxLength(150)
                            ->helperText('Tautan pengaturan kata sandi dikirim ke email ini. Email harus belum digunakan akun SSB lain.')
                            ->rules([Rule::unique(User::class, 'email')])
                            ->mutateStateForValidationUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->dehydrateStateUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state)),
                    ])
                    ->modalHeading('Buat akun admin SSB')
                    ->modalDescription('Tenant SSB dan akun admin akan dibuat. Tautan untuk mengatur kata sandi dikirim melalui email.')
                    ->modalSubmitActionLabel('Buat akun dan kirim tautan')
                    ->action(function (array $data, TenantApplication $record): void {
                        abort_unless(TenantApplicationResource::canEdit($record), 403);

                        app(ProvisionTenantAccount::class)($record, $data);

                        Notification::make()
                            ->title('Akun admin SSB berhasil dibuat')
                            ->body('Tautan pengaturan kata sandi telah dikirim ke email admin.')
                            ->success()
                            ->send();
                    })
                    ->visible(fn (TenantApplication $record): bool => $record->status === TenantApplication::STATUS_APPROVED
                        && $record->tenant_id === null
                        && TenantApplicationResource::canEdit($record)),
                Action::make('approve')
                    ->label('Setujui')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Setujui pengajuan SSB')
                    ->modalDescription('Status pengajuan akan berubah menjadi disetujui dan tercatat atas nama Anda.')
                    ->action(function (TenantApplication $record): void {
                        $reviewer = auth('lts')->user();
                        abort_unless($reviewer instanceof LtsUser, 403);

                        app(ReviewTenantApplication::class)->review(
                            $record,
                            $reviewer,
                            TenantApplication::STATUS_APPROVED,
                        );

                        Notification::make()->title('Pengajuan SSB disetujui')->success()->send();
                    })
                    ->visible(fn (TenantApplication $record): bool => $record->status === TenantApplication::STATUS_PENDING
                        && TenantApplicationResource::canEdit($record)),
                Action::make('reject')
                    ->label('Tolak')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->schema([
                        Textarea::make('review_note')
                            ->label('Alasan penolakan')
                            ->required()
                            ->maxLength(3000)
                            ->rows(4),
                    ])
                    ->modalHeading('Tolak pengajuan SSB')
                    ->modalSubmitActionLabel('Tolak pengajuan')
                    ->action(function (array $data, TenantApplication $record): void {
                        $reviewer = auth('lts')->user();
                        abort_unless($reviewer instanceof LtsUser, 403);

                        app(ReviewTenantApplication::class)->review(
                            $record,
                            $reviewer,
                            TenantApplication::STATUS_REJECTED,
                            $data['review_note'],
                        );

                        Notification::make()->title('Pengajuan SSB ditolak')->success()->send();
                    })
                    ->visible(fn (TenantApplication $record): bool => $record->status === TenantApplication::STATUS_PENDING
                        && TenantApplicationResource::canEdit($record)),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada pendaftaran SSB')
            ->emptyStateDescription('Pengajuan SSB dari formulir publik akan muncul di sini.');
    }
}
