<?php

namespace App\Filament\Lts\Resources\Cms\FeaturedSsbs;

use App\Filament\Lts\Resources\Cms\CmsResource;
use App\Filament\Lts\Resources\Cms\FeaturedSsbs\Pages\ManageFeaturedSsbs;
use App\Models\FeaturedSsb;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FeaturedSsbResource extends CmsResource
{
    protected static ?string $model = FeaturedSsb::class;

    protected static ?string $viewPermission = 'cms.view';

    protected static ?string $managePermission = 'cms.featured-ssbs.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $navigationLabel = 'SSB Pilihan Landing';

    protected static ?string $modelLabel = 'SSB pilihan';

    protected static ?string $pluralModelLabel = 'SSB pilihan landing';

    protected static ?int $navigationSort = 6;

    public static function table(Table $table): Table
    {
        $landingPositions = null;

        $positionOf = function (FeaturedSsb $record) use (&$landingPositions): ?int {
            $landingPositions ??= array_flip(FeaturedSsb::landingTenantIds());

            return isset($landingPositions[(string) $record->tenant_id]) ? $landingPositions[(string) $record->tenant_id] + 1 : null;
        };

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('tenant'))
            ->description('Urutan SSB di halaman utama. Klik "Ubah" untuk menambah, menghapus, atau menyeret urutan. Landing menampilkan ' . FeaturedSsb::LANDING_LIMIT . ' SSB teratas. Selama daftar ini kosong, landing menampilkan SSB terbaru secara otomatis.')
            ->columns([
                TextColumn::make('position')
                    ->label('No.')
                    ->rowIndex(),
                TextColumn::make('tenant.name')
                    ->label('SSB')
                    ->weight('medium')
                    ->description(fn (FeaturedSsb $record): ?string => $record->tenant?->main_city),
                TextColumn::make('landing_position')
                    ->label('Di landing')
                    ->badge()
                    ->state(function (FeaturedSsb $record) use ($positionOf): string {
                        $position = $positionOf($record);

                        return match (true) {
                            $position === null => 'Tidak tampil (SSB nonaktif)',
                            $position > FeaturedSsb::LANDING_LIMIT => 'Di luar ' . FeaturedSsb::LANDING_LIMIT . ' teratas',
                            default => 'Tampil di landing',
                        };
                    })
                    ->color(fn (string $state): string => str_starts_with($state, 'Tampil') ? 'success' : 'gray'),
            ])
            ->defaultSort('sort_order')
            ->paginated(false)
            ->emptyStateHeading('Belum ada SSB pilihan')
            ->emptyStateDescription('Klik "Tambah SSB" lalu centang SSB yang ingin tampil di bagian "Temukan SSB" halaman utama.')
            ->emptyStateIcon(Heroicon::OutlinedBuildingOffice2);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFeaturedSsbs::route('/'),
        ];
    }
}
