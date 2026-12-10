<?php

namespace App\Filament\App\Resources\Galleries\Schemas;

use App\Enums\CmsPublicationStatus;
use App\Models\Gallery;
use App\Support\CmsImageUpload;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GalleryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi galeri')
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul')
                            ->required()
                            ->maxLength(220)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, ?string $state): mixed => $set('slug', Str::slug($state ?? ''))),
                        TextInput::make('slug')
                            ->label('Slug')
                            ->required()
                            ->maxLength(220)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->disabled(fn (?Gallery $record): bool => $record?->status === CmsPublicationStatus::Published)
                            ->rules(fn (?Gallery $record): array => [
                                Rule::unique('galleries', 'slug')
                                    ->where('tenant_id', auth()->user()?->tenant_id)
                                    ->ignore($record?->getKey()),
                            ]),
                        Textarea::make('description')
                            ->label('Deskripsi')
                            ->rows(3)
                            ->maxLength(2000)
                            ->columnSpanFull(),
                        Select::make('status')
                            ->label('Status')
                            ->options(CmsPublicationStatus::class)
                            ->required()
                            ->default(CmsPublicationStatus::Draft),
                        DateTimePicker::make('published_at')
                            ->label('Jadwal terbit')
                            ->seconds(false),
                    ])
                    ->columns(2),
                Section::make('Foto galeri')
                    ->description('Urutkan foto dengan drag and drop. Setiap foto disimpan di S3 dan dikonversi ke WebP.')
                    ->schema([
                        Repeater::make('items')
                            ->label('Foto')
                            ->relationship()
                            ->schema([
                                CmsImageUpload::configure(
                                    SpatieMediaLibraryFileUpload::make('image'),
                                    guidance: 'Foto galeri bebas rasio. Periksa pratinjau editor agar subjek foto terlihat utuh.',
                                )
                                    ->label('Foto')
                                    ->collection('image')
                                    ->required()
                                    ->columnSpanFull(),
                                TextInput::make('alt_text')
                                    ->label('Teks alternatif')
                                    ->required()
                                    ->maxLength(255),
                                Textarea::make('caption')
                                    ->label('Keterangan')
                                    ->rows(2)
                                    ->maxLength(1000),
                            ])
                            ->columns(2)
                            ->orderColumn('sort_order')
                            ->reorderable()
                            ->collapsible()
                            ->addActionLabel('Tambah foto')
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
