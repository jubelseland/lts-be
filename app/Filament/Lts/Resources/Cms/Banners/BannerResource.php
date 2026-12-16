<?php

namespace App\Filament\Lts\Resources\Cms\Banners;

use App\Enums\DisplayWindowStatus;
use App\Filament\Lts\Resources\Cms\Banners\Pages\CreateBanner;
use App\Filament\Lts\Resources\Cms\Banners\Pages\EditBanner;
use App\Filament\Lts\Resources\Cms\Banners\Pages\ListBanners;
use App\Filament\Lts\Resources\Cms\CmsResource;
use App\Models\Banner;
use App\Rules\SafeCmsUrl;
use App\Support\CmsImageUpload;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BannerResource extends CmsResource
{
    protected static ?string $model = Banner::class;

    protected static ?string $viewPermission = 'cms.view';

    protected static ?string $managePermission = 'cms.banners.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Banner';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Section::make('Banner')->schema([
            TextInput::make('title')->label('Judul')->maxLength(220), Textarea::make('subtitle')->label('Subjudul')->rows(2),
            CmsImageUpload::configure(
                SpatieMediaLibraryFileUpload::make('image'),
                aspectRatio: '8:3',
                guidance: 'Potong gambar ke rasio banner 8:3 saat unggah. Disarankan minimal 1600 × 600 piksel.',
            )
                ->label('Gambar')
                ->collection('image')
                ->required(),
            TextInput::make('alt_text')->label('Teks alternatif')->required()->maxLength(255),
            TextInput::make('cta_label')->label('Teks tombol')->maxLength(120), TextInput::make('cta_url')->label('URL tombol')->rules([new SafeCmsUrl(allowRelative: true)])->maxLength(2048),
            Toggle::make('is_active')->label('Aktif')->default(true), DateTimePicker::make('starts_at')->label('Mulai tayang (WIB)')->seconds(false)->timezone(TenantTimezone::DEFAULT)->helperText('Kosongkan untuk tayang langsung. Waktu dalam WIB.'),
            DateTimePicker::make('ends_at')->label('Akhir tayang (WIB)')->seconds(false)->timezone(TenantTimezone::DEFAULT)->afterOrEqual('starts_at')->helperText('Kosongkan agar tayang tanpa batas. Waktu dalam WIB.'), TextInput::make('sort_order')->label('Urutan tampil')->numeric()->default(0)->minValue(0),
        ])->columns(2)]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Judul')->searchable()->placeholder('Tanpa judul'),
            TextColumn::make('display_window_status')->label('Status')->badge()
                ->state(fn (Banner $record): DisplayWindowStatus => $record->displayWindowStatus()),
            TextColumn::make('starts_at')->label('Mulai (WIB)')->dateTime(timezone: TenantTimezone::DEFAULT)->sortable(), TextColumn::make('ends_at')->label('Berakhir (WIB)')->dateTime(timezone: TenantTimezone::DEFAULT)->sortable(),
            TextColumn::make('sort_order')->label('Urutan')->sortable(),
        ])->filters([
            SelectFilter::make('display_window_status')->label('Status tayang')->options(DisplayWindowStatus::class)
                ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                    ? $query->withDisplayWindowStatus(DisplayWindowStatus::from($data['value']))
                    : $query),
            Filter::make('ending_soon')->label('Segera berakhir (7 hari)')->toggle()
                ->query(fn (Builder $query): Builder => $query->endingWithinDays(7)),
        ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->persistFiltersInSession()
            ->recordActions([
                EditAction::make()->visible(fn (Banner $record): bool => static::canEdit($record)),
                DeleteAction::make()->label('Hapus')->visible(fn (Banner $record): bool => static::canDelete($record)),
            ])
            ->emptyStateHeading('Belum ada banner')->emptyStateDescription('Tambahkan banner dan atur periode tayangnya.')->defaultSort('sort_order');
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
            'index' => ListBanners::route('/'),
            'create' => CreateBanner::route('/create'),
            'edit' => EditBanner::route('/{record}/edit'),
        ];
    }
}
