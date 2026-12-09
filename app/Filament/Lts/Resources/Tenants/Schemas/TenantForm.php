<?php

namespace App\Filament\Lts\Resources\Tenants\Schemas;

use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantSubdomainRegistry;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class TenantForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Profil & Portal SSB')
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextInput::make('name')
                            ->label('Nama SSB')
                            ->required()
                            ->maxLength(150),
                        TextInput::make('short_name')
                            ->label('Nama singkat')
                            ->maxLength(80),
                        TextInput::make('subdomain')
                            ->label('Subdomain portal')
                            ->required()
                            ->maxLength(63)
                            ->regex('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/')
                            ->helperText('Alamat portal: subdomain.' . config('tenancy.base_domain'))
                            ->rules([
                                function (?Model $record): Closure {
                                    return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                        if (! app(TenantSubdomainRegistry::class)->isAvailableForProvisioning(
                                            (string) $value,
                                            $record instanceof Tenant ? (string) $record->getKey() : null,
                                        )) {
                                            $fail('Subdomain sudah dipakai SSB lain atau masih menunggu persetujuan.');
                                        }
                                    };
                                },
                            ]),
                        Select::make('status')
                            ->label('Status SSB')
                            ->options([
                                'active' => 'Aktif',
                                'suspended' => 'Ditangguhkan',
                                'inactive' => 'Nonaktif',
                            ])
                            ->default('active')
                            ->required()
                            ->native(false),
                        TextInput::make('academy_code')
                            ->label('Kode akademi')
                            ->maxLength(50),
                        TextInput::make('owner_name')
                            ->label('Pemilik / penanggung jawab')
                            ->maxLength(150),
                        TextInput::make('email')
                            ->label('Email SSB')
                            ->email()
                            ->maxLength(150),
                        TextInput::make('phone')
                            ->label('Telepon / WhatsApp')
                            ->maxLength(30),
                        TextInput::make('main_city')
                            ->label('Kota / Kabupaten')
                            ->maxLength(100),
                        TextInput::make('main_province')
                            ->label('Provinsi')
                            ->maxLength(100),
                        Textarea::make('main_address')
                            ->label('Alamat lengkap')
                            ->rows(3)
                            ->maxLength(2000)
                            ->columnSpanFull(),
                    ]),
                ])
                ->columnSpanFull(),
            Section::make('Ringkasan Operasional SSB')
                ->schema([
                    Grid::make(['default' => 1, 'md' => 4])->schema([
                        TextEntry::make('zone_display')
                            ->label('Zona LTS')
                            ->state(fn (?Tenant $record): string => $record?->zone?->name
                                ? $record->zone->name . ($record->zone->region?->name ? " ({$record->zone->region->name})" : '')
                                : 'Belum masuk zona'),
                        TextEntry::make('students_count_display')
                            ->label('Total siswa')
                            ->state(fn (?Tenant $record): string => number_format($record?->students()->count() ?? 0, 0, ',', '.')),
                        TextEntry::make('employees_count_display')
                            ->label('Official & pelatih')
                            ->state(fn (?Tenant $record): string => number_format($record?->employees()->count() ?? 0, 0, ',', '.')),
                        TextEntry::make('super_admin_count_display')
                            ->label('Super Admin SSB aktif')
                            ->state(fn (?Tenant $record): string => number_format($record?->users()
                                ->where('is_active', true)
                                ->whereHas('roles', fn ($query) => $query->where('roles.code', 'admin'))
                                ->count() ?? 0, 0, ',', '.')),
                    ]),
                ])
                ->columnSpanFull()
                ->visible(fn (?Model $record): bool => $record instanceof Tenant),
            Section::make('Akun Super Admin SSB Awal (Opsional)')
                ->description('Isi jika ingin langsung membuat akun Super Admin untuk SSB ini. Anda juga bisa menambahkannya nanti di halaman Kelola SSB.')
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextInput::make('admin_name')
                            ->label('Nama Super Admin')
                            ->maxLength(150)
                            ->required(fn (Get $get): bool => filled($get('admin_email')) || filled($get('admin_password'))),
                        TextInput::make('admin_email')
                            ->label('Email Super Admin')
                            ->email()
                            ->maxLength(150)
                            ->unique(table: User::class, column: 'email')
                            ->required(fn (Get $get): bool => filled($get('admin_name')) || filled($get('admin_password')))
                            ->validationMessages([
                                'unique' => 'Email ini sudah digunakan akun SSB lain.',
                            ]),
                        TextInput::make('admin_password')
                            ->label('Kata sandi awal (opsional)')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->maxLength(255)
                            ->helperText('Kosongkan untuk mengirim tautan atur kata sandi ke email admin.'),
                    ]),
                ])
                ->columnSpanFull()
                ->visible(fn (?Model $record): bool => ! $record instanceof Tenant),
        ]);
    }
}
