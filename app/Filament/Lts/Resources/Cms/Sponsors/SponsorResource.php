<?php

namespace App\Filament\Lts\Resources\Cms\Sponsors;

use App\Filament\Lts\Resources\Cms\CmsResource;
use App\Filament\Lts\Resources\Cms\Sponsors\Pages\CreateSponsor;
use App\Filament\Lts\Resources\Cms\Sponsors\Pages\EditSponsor;
use App\Filament\Lts\Resources\Cms\Sponsors\Pages\ListSponsors;
use App\Models\Sponsor;
use App\Rules\SafeCmsUrl;
use App\Support\CmsImageUpload;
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
use Filament\Tables\Table;

class SponsorResource extends CmsResource
{
    protected static ?string $model = Sponsor::class;

    protected static ?string $viewPermission = 'cms.view';

    protected static ?string $managePermission = 'cms.sponsors.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Sponsor';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Section::make('Sponsor')->schema([
            TextInput::make('name')->label('Nama')->required()->maxLength(180),
            CmsImageUpload::configure(
                SpatieMediaLibraryFileUpload::make('logo'),
                guidance: 'Logo ditampilkan utuh dan tidak dipotong. Disarankan bidang transparan sekitar 600 × 200 piksel.',
            )
                ->label('Logo')
                ->collection('logo')
                ->required(),
            TextInput::make('alt_text')->label('Teks alternatif')->maxLength(255), TextInput::make('website_url')->label('Website')->rules([new SafeCmsUrl])->maxLength(2048),
            Textarea::make('description')->rows(3)->maxLength(2000), Toggle::make('is_active')->label('Aktif')->default(true),
            Toggle::make('show_in_ecosystem_strip')->label('Tampilkan di mitra utama')->default(false)
                ->helperText('Logo tampil pada strip tepat di bawah judul ekosistem sepak bola Indonesia.'),
            Toggle::make('show_in_sponsors_section')->label('Tampilkan di bagian sponsor')->default(true)
                ->helperText('Logo tampil pada bagian sponsor di bawah halaman utama.'),
            DateTimePicker::make('starts_at')->label('Mulai tayang')->seconds(false), DateTimePicker::make('ends_at')->label('Akhir tayang')->seconds(false)->afterOrEqual('starts_at'),
            TextInput::make('sort_order')->numeric()->default(0)->minValue(0),
        ])->columns(2)]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('is_active')->label('Status')->badge()->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            TextColumn::make('show_in_ecosystem_strip')->label('Mitra utama')->badge()
                ->formatStateUsing(fn (bool $state): string => $state ? 'Tampil' : 'Tidak tampil')
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            TextColumn::make('show_in_sponsors_section')->label('Bagian sponsor')->badge()
                ->formatStateUsing(fn (bool $state): string => $state ? 'Tampil' : 'Tidak tampil')
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            TextColumn::make('starts_at')->label('Mulai')->dateTime()->sortable(), TextColumn::make('ends_at')->label('Berakhir')->dateTime()->sortable(),
            TextColumn::make('sort_order')->label('Urutan')->sortable(),
        ])->recordActions([
            EditAction::make()->visible(fn (Sponsor $record): bool => static::canEdit($record)),
            DeleteAction::make()->label('Hapus')->visible(fn (Sponsor $record): bool => static::canDelete($record)),
        ])
            ->emptyStateHeading('Belum ada sponsor')->emptyStateDescription('Tambahkan sponsor untuk ditampilkan pada publikasi mendatang.')->defaultSort('sort_order');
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
            'index' => ListSponsors::route('/'),
            'create' => CreateSponsor::route('/create'),
            'edit' => EditSponsor::route('/{record}/edit'),
        ];
    }
}
