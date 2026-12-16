<?php

namespace App\Filament\Lts\Resources\Cms\EcosystemPartners;

use App\Enums\DisplayWindowStatus;
use App\Filament\Lts\Resources\Cms\CmsResource;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages\CreateEcosystemPartner;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages\EditEcosystemPartner;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages\ListEcosystemPartners;
use App\Models\EcosystemPartner;
use App\Support\CmsImageUpload;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EcosystemPartnerResource extends CmsResource
{
    protected static ?string $model = EcosystemPartner::class;

    protected static ?string $viewPermission = 'cms.view';

    protected static ?string $managePermission = 'cms.ecosystem-partners.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Mitra Ekosistem';

    protected static ?string $modelLabel = 'Mitra ekosistem';

    protected static ?string $pluralModelLabel = 'Mitra ekosistem';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Section::make('Mitra ekosistem')
            ->description('Logo tampil berjalan pada strip tepat di bawah judul "Dirancang untuk ekosistem sepak bola Indonesia" di halaman utama.')
            ->schema([
                TextInput::make('name')->label('Nama')->required()->maxLength(180),
                CmsImageUpload::configure(
                    SpatieMediaLibraryFileUpload::make('logo'),
                    guidance: 'Logo ditampilkan utuh dan tidak dipotong. Disarankan bidang transparan sekitar 600 × 200 piksel.',
                )
                    ->label('Logo')
                    ->collection('logo')
                    ->required(),
                TextInput::make('alt_text')->label('Teks alternatif')->maxLength(255),
                Toggle::make('is_active')->label('Aktif')->default(true),
                DateTimePicker::make('starts_at')->label('Mulai tayang (WIB)')->seconds(false)->timezone(TenantTimezone::DEFAULT)->helperText('Kosongkan untuk tayang langsung. Waktu dalam WIB.'),
                DateTimePicker::make('ends_at')->label('Akhir tayang (WIB)')->seconds(false)->timezone(TenantTimezone::DEFAULT)->afterOrEqual('starts_at')->helperText('Kosongkan agar tayang tanpa batas. Waktu dalam WIB.'),
                TextInput::make('sort_order')->label('Urutan tampil')->numeric()->default(0)->minValue(0),
            ])->columns(2)]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('display_window_status')->label('Status')->badge()
                ->state(fn (EcosystemPartner $record): DisplayWindowStatus => $record->displayWindowStatus()),
            TextColumn::make('starts_at')->label('Mulai (WIB)')->dateTime(timezone: TenantTimezone::DEFAULT)->sortable(),
            TextColumn::make('ends_at')->label('Berakhir (WIB)')->dateTime(timezone: TenantTimezone::DEFAULT)->sortable(),
            TextColumn::make('sort_order')->label('Urutan')->sortable(),
        ])->filters([
            SelectFilter::make('display_window_status')->label('Status tayang')->options(DisplayWindowStatus::class)
                ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                    ? $query->withDisplayWindowStatus(DisplayWindowStatus::from($data['value']))
                    : $query),
        ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'xl' => 3])
            ->persistFiltersInSession()
            ->recordActions([
                EditAction::make()->visible(fn (EcosystemPartner $record): bool => static::canEdit($record)),
                DeleteAction::make()->label('Hapus')->visible(fn (EcosystemPartner $record): bool => static::canDelete($record)),
            ])
            ->emptyStateHeading('Belum ada mitra ekosistem')
            ->emptyStateDescription('Tambahkan mitra agar logonya tampil pada strip ekosistem di halaman utama.')
            ->defaultSort('sort_order');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEcosystemPartners::route('/'),
            'create' => CreateEcosystemPartner::route('/create'),
            'edit' => EditEcosystemPartner::route('/{record}/edit'),
        ];
    }
}
