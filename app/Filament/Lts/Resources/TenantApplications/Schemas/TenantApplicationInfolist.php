<?php

namespace App\Filament\Lts\Resources\TenantApplications\Schemas;

use App\Enums\BillingCycle;
use App\Models\TenantApplication;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TenantApplicationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi akademi')
                ->schema([
                    TextEntry::make('academy_name')->label('Nama SSB'),
                    TextEntry::make('subdomain')
                        ->label('Subdomain portal')
                        ->formatStateUsing(fn (string $state): string => $state . '.' . config('tenancy.base_domain')),
                    TextEntry::make('website')->label('Website / media sosial')
                        ->url(fn (?string $state): ?string => filled($state) ? $state : null)
                        ->placeholder('Tidak dicantumkan'),
                    TextEntry::make('province')->label('Provinsi'),
                    TextEntry::make('city')->label('Kabupaten / kota'),
                    TextEntry::make('district')->label('Kecamatan')->placeholder('Tidak dicantumkan'),
                    TextEntry::make('village')->label('Desa / kelurahan')->placeholder('Tidak dicantumkan'),
                    TextEntry::make('postal_code')->label('Kode pos')->placeholder('Tidak tersedia'),
                    TextEntry::make('address')->label('Alamat akademi')->placeholder('Tidak dicantumkan')->columnSpanFull(),
                    TextEntry::make('message')->label('Tentang SSB')->placeholder('Tidak ada keterangan')->columnSpanFull(),
                ])
                ->columns(2),
            Section::make('Narahubung')
                ->schema([
                    TextEntry::make('contact_name')->label('Nama'),
                    TextEntry::make('phone')->label('WhatsApp')->copyable(),
                    TextEntry::make('email')->label('Email')->copyable(),
                    TextEntry::make('created_at')->label('Diajukan pada')->dateTime('d M Y, H:i'),
                ])
                ->columns(2),
            Section::make('Paket langganan')
                ->schema([
                    TextEntry::make('subscriptionPlan.name')->label('Paket'),
                    TextEntry::make('billing_cycle')->label('Siklus'),
                    TextEntry::make('month_count')->label('Jumlah bulan')
                        ->visible(fn (TenantApplication $record): bool => $record->billing_cycle === BillingCycle::Monthly),
                ])
                ->columns(3)
                ->visible(fn (TenantApplication $record): bool => $record->subscription_plan_id !== null),
            Section::make('Peninjauan')
                ->schema([
                    TextEntry::make('status')->label('Keputusan')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        default => 'Menunggu',
                    }),
                    TextEntry::make('reviewer.name')->label('Ditinjau oleh')->placeholder('Belum ditinjau'),
                    TextEntry::make('reviewed_at')->label('Waktu peninjauan')->dateTime('d M Y, H:i')->placeholder('Belum ditinjau'),
                    TextEntry::make('review_note')->label('Alasan penolakan')->placeholder('Tidak ada catatan')->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }
}
