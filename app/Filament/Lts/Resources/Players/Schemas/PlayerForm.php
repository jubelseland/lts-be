<?php

namespace App\Filament\Lts\Resources\Players\Schemas;

use App\Support\CmsImageUpload;
use App\Support\CmsMediaPolicy;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PlayerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas pemain')->schema([
                    TextInput::make('name')->label('Nama pemain')->required()->maxLength(180)->autocomplete('name'),
                    DatePicker::make('date_of_birth')->label('Tanggal lahir')->required()->native(false)->displayFormat('d/m/Y'),
                    CmsImageUpload::saveAsWebp(SpatieMediaLibraryFileUpload::make('photo')->label('Foto pemain')->collection('photo')->image()
                        ->acceptedFileTypes(CmsMediaPolicy::MIME_TYPES)->maxSize(CmsMediaPolicy::MAX_SIZE_KB)->disk(CmsMediaPolicy::STORAGE_DISK)
                        ->helperText('Format JPG, PNG, atau WebP; maksimal 5 MB. Gambar dikompres ke WebP.')),
                    Toggle::make('is_active')->label('Pemain aktif')->default(true),
                ])->columns(2),
            ]);
    }
}
