<?php

namespace App\Filament\App\Resources\TenantCmsProfiles\Tables;

use App\Filament\App\Resources\TenantCmsProfiles\TenantCmsProfileResource;
use App\Models\TenantCmsProfile;
use App\Support\TenantTimezone;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TenantCmsProfilesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('tenant.name')->label('Akademi')->searchable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime()
                    ->timezone(fn (): string => TenantTimezone::forUser(auth()->user()))
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->emptyStateHeading('Profil SSB belum dibuat')
            ->emptyStateDescription('Buat profil agar visi, pendaftaran, biaya, dan dokumen SSB tampil di halaman publik.')
            ->recordActions([
                EditAction::make()->visible(fn (TenantCmsProfile $record): bool => TenantCmsProfileResource::canEdit($record)),
            ]);
    }
}
