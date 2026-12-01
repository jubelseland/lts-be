<?php

namespace App\Filament\App\Resources\Galleries;

use App\Filament\App\Resources\Galleries\Pages\CreateGallery;
use App\Filament\App\Resources\Galleries\Pages\EditGallery;
use App\Filament\App\Resources\Galleries\Pages\ListGalleries;
use App\Filament\App\Resources\Galleries\Schemas\GalleryForm;
use App\Filament\App\Resources\Galleries\Tables\GalleriesTable;
use App\Filament\App\Resources\TenantResource;
use App\Models\Gallery;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

/** @extends TenantResource<Gallery> */
class GalleryResource extends TenantResource
{
    protected static ?string $model = Gallery::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Manajemen Konten';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Galeri';

    protected static ?string $modelLabel = 'galeri';

    protected static ?string $pluralModelLabel = 'galeri';

    protected static string $viewPermission = 'gallery.view';

    protected static ?string $createPermission = 'gallery.create';

    protected static ?string $updatePermission = 'gallery.update';

    protected static ?string $deletePermission = 'gallery.delete';

    public static function form(Schema $schema): Schema
    {
        return GalleryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return GalleriesTable::configure($table);
    }

    public static function deleteConfirmationDescription(Gallery $gallery): string
    {
        $itemCount = (int) ($gallery->getAttribute('items_count') ?? $gallery->items()->count());

        if ($itemCount === 0) {
            return 'Galeri ini tidak memiliki foto terkait.';
        }

        $itemDetails = $gallery->items()
            ->limit(4)
            ->get(['alt_text', 'caption'])
            ->map(fn ($item): string => Str::limit($item->caption ?: $item->alt_text ?: 'Foto tanpa keterangan', 80))
            ->implode('; ');
        $description = 'Galeri ini memiliki ' . $itemCount . ' foto: ' . $itemDetails;

        if ($itemCount > 4) {
            $description .= '; dan ' . ($itemCount - 4) . ' foto lainnya';
        }

        return $description . '. Jika dihapus, semua foto terkait dan file gambarnya ikut dihapus.';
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
            'index' => ListGalleries::route('/'),
            'create' => CreateGallery::route('/create'),
            'edit' => EditGallery::route('/{record}/edit'),
        ];
    }
}
