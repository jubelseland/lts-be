<?php

namespace App\Filament\Lts\Resources\TenantApplications\Tables;

use App\Actions\TenantApplications\ProvisionTenantAccount;
use App\Actions\TenantApplications\ReviewTenantApplication;
use App\Filament\Lts\Resources\TenantApplications\TenantApplicationResource;
use App\Models\TenantApplication;
use App\Models\User;
use App\Services\TenantSlugRegistry;
use App\Support\EmailNormalizer;
use Carbon\CarbonImmutable;
use Closure;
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
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TenantApplicationsTable
{
    /** @param class-string<TenantApplicationResource> $resource */
    public static function configure(Table $table, string $resource): Table
    {
        return $table
            ->columns([
                TextColumn::make('academy_name')->label('Nama SSB')->searchable()->sortable()->weight('bold'),
                TextColumn::make('slug')->label('Alamat halaman')->searchable()
                    ->formatStateUsing(fn (string $state): string => route('ssb.detail', ['slug' => $state], false)),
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
                TextColumn::make('tenant_id')->label('Halaman & Akun')->badge()
                    ->formatStateUsing(fn (?string $state, TenantApplication $record): string => filled($state)
                        ? 'Halaman Siap'
                        : ($record->status === TenantApplication::STATUS_APPROVED ? 'Perlu Aktivasi' : 'Menunggu ACC'))
                    ->color(fn (?string $state, TenantApplication $record): string => filled($state)
                        ? 'success'
                        : ($record->status === TenantApplication::STATUS_APPROVED ? 'warning' : 'gray')),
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
                            ->helperText('Email harus belum digunakan akun SSB lain.')
                            ->rules([Rule::unique(User::class, 'email')])
                            ->mutateStateForValidationUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->dehydrateStateUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state)),
                        self::initialPasswordInput('password'),
                    ])
                    ->modalHeading('Buat akun admin SSB')
                    ->modalDescription('Tenant SSB dan akun admin akan dibuat. Email akun dan kata sandi awal dikirim otomatis ke email admin.')
                    ->modalSubmitActionLabel('Buat akun')
                    ->action(function (array $data, TenantApplication $record) use ($resource): void {
                        abort_unless($resource::canEdit($record), 403);

                        app(ProvisionTenantAccount::class)($record, [
                            'name' => (string) ($data['name'] ?? ''),
                            'email' => (string) ($data['email'] ?? ''),
                            'password' => (string) ($data['password'] ?? ''),
                        ]);

                        Notification::make()
                            ->title('Akun admin SSB berhasil dibuat')
                            ->body('Email akun dan kata sandi awal sedang dikirim otomatis ke admin SSB.')
                            ->success()
                            ->send();
                    })
                    ->visible(fn (TenantApplication $record): bool => $record->status === TenantApplication::STATUS_APPROVED
                        && $record->tenant_id === null
                        && $resource::canEdit($record)),
                Action::make('approve')
                    ->label('Setujui')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->schema([
                        TextInput::make('slug')
                            ->label('Alamat halaman SSB (slug)')
                            ->default(fn (TenantApplication $record): string => $record->slug)
                            ->prefix(url('/ssb') . '/')
                            ->required()
                            ->maxLength(63)
                            ->mutateStateForValidationUsing(fn (?string $state): string => app(TenantSlugRegistry::class)->normalize((string) $state))
                            ->dehydrateStateUsing(fn (?string $state): string => app(TenantSlugRegistry::class)->normalize((string) $state))
                            ->rule(static function (TenantApplication $record): Closure {
                                return static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                    $registry = app(TenantSlugRegistry::class);

                                    if (! $registry->isAvailableForProvisioning((string) $value, exceptApplicationId: (string) $record->getKey())) {
                                        $fail('Slug tidak valid atau sudah digunakan oleh SSB lain.');
                                    }
                                };
                            }),
                        TextInput::make('admin_name')
                            ->label('Nama Super Admin SSB')
                            ->default(fn (TenantApplication $record): string => $record->contact_name)
                            ->required()
                            ->maxLength(150),
                        TextInput::make('admin_email')
                            ->label('Email akun Super Admin SSB')
                            ->email()
                            ->default(fn (TenantApplication $record): string => $record->email)
                            ->required()
                            ->maxLength(150)
                            ->helperText('Akun ini otomatis dijadikan Super Admin SSB.')
                            ->rules([Rule::unique(User::class, 'email')])
                            ->mutateStateForValidationUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->dehydrateStateUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state)),
                        self::initialPasswordInput('admin_password'),
                    ])
                    ->modalHeading('Setujui & Aktifkan SSB')
                    ->modalDescription('Persetujuan akan langsung membuat SSB aktif, menetapkan akun Super Admin, dan menyiapkan halaman publik. Email akun dan kata sandi awal dikirim otomatis ke email Super Admin.')
                    ->modalSubmitActionLabel('Setujui & Aktifkan SSB')
                    ->action(function (array $data, TenantApplication $record) use ($resource): void {
                        $reviewer = $resource::operator();
                        abort_unless($reviewer !== null && $resource::canEdit($record), 403);

                        $updated = app(ReviewTenantApplication::class)->review(
                            $record,
                            $reviewer,
                            TenantApplication::STATUS_APPROVED,
                            null,
                            $data,
                        );

                        $pageUrl = route('ssb.detail', ['slug' => $updated->slug]);
                        $adminEmail = (string) ($data['admin_email'] ?? $updated->email);
                        $body = "Halaman {$pageUrl} dan akun Super Admin SSB telah disiapkan. Email akun dan kata sandi awal sedang dikirim otomatis ke {$adminEmail}.";

                        Notification::make()
                            ->title('Pengajuan SSB disetujui')
                            ->body($body)
                            ->success()
                            ->send();
                    })
                    ->visible(fn (TenantApplication $record): bool => $record->status === TenantApplication::STATUS_PENDING
                        && $resource::canEdit($record)),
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
                    ->modalDescription('Alasan penolakan dikirim otomatis ke email pendaftar.')
                    ->modalSubmitActionLabel('Tolak pengajuan')
                    ->action(function (array $data, TenantApplication $record) use ($resource): void {
                        $reviewer = $resource::operator();
                        abort_unless($reviewer !== null && $resource::canEdit($record), 403);

                        app(ReviewTenantApplication::class)->review(
                            $record,
                            $reviewer,
                            TenantApplication::STATUS_REJECTED,
                            $data['review_note'],
                        );

                        Notification::make()
                            ->title('Pengajuan SSB ditolak')
                            ->body('Alasan penolakan sedang dikirim otomatis ke email pendaftar.')
                            ->success()
                            ->send();
                    })
                    ->visible(fn (TenantApplication $record): bool => $record->status === TenantApplication::STATUS_PENDING
                        && $resource::canEdit($record)),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada pendaftaran SSB')
            ->emptyStateDescription('Pengajuan SSB dari formulir publik akan muncul di sini.');
    }

    private static function initialPasswordInput(string $name): TextInput
    {
        return TextInput::make($name)
            ->label('Kata sandi awal')
            ->default(fn (): string => Str::password(12, symbols: false))
            ->required()
            ->minLength(8)
            ->maxLength(100)
            ->helperText('Dikirim otomatis bersama email akun ke admin SSB. Admin dapat menggantinya lewat "Lupa kata sandi?" di halaman masuk.');
    }
}
