<?php

namespace App\Filament\App\Resources\Galleries\Schemas;

use App\Enums\CmsPublicationStatus;
use App\Models\Gallery;
use App\Models\GalleryItem;
use App\Support\CmsImageUpload;
use App\Support\CmsMediaPolicy;
use App\Support\TenantTimezone;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GalleryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('1. Informasi galeri')
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul galeri')
                            ->placeholder('Contoh: Latihan gabungan akhir tahun')
                            ->required()
                            ->maxLength(220)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set, ?Gallery $record, ?string $old, ?string $state): void {
                                if (blank($get('slug')) || $get('slug') === static::availableSlug($old, $record)) {
                                    $set('slug', static::availableSlug($state, $record));
                                }
                            }),
                        Textarea::make('description')
                            ->label('Deskripsi (opsional)')
                            ->helperText('Dipakai sebagai keterangan foto yang tidak punya keterangan sendiri.')
                            ->rows(3)
                            ->maxLength(2000),
                    ])
                    ->columnSpanFull(),
                Section::make('2. Foto')
                    ->description('Tambahkan satu per satu, lalu seret untuk mengatur urutan tampil.')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->relationship()
                            ->schema([
                                ImageEntry::make('current_photo')
                                    ->label('Foto tersimpan')
                                    ->disk(CmsMediaPolicy::STORAGE_DISK)
                                    ->checkFileExistence(false)
                                    ->imageHeight(140)
                                    ->state(fn (?Model $record): ?string => static::photoUrl($record))
                                    ->visible(fn (?Model $record): bool => static::photoUrl($record) !== null)
                                    ->columnSpanFull(),
                                CmsImageUpload::configure(
                                    SpatieMediaLibraryFileUpload::make('image'),
                                    guidance: 'Rasio bebas.',
                                )
                                    ->label('Berkas foto')
                                    ->collection('image')
                                    ->required()
                                    ->columnSpanFull(),
                                TextInput::make('alt_text')
                                    ->label('Judul foto (opsional)')
                                    ->helperText('Kosongkan untuk memakai judul galeri.')
                                    ->maxLength(255)
                                    ->live(onBlur: true)
                                    ->dehydrateStateUsing(fn (?string $state): string => trim((string) $state)),
                                Textarea::make('caption')
                                    ->label('Keterangan (opsional)')
                                    ->rows(2)
                                    ->maxLength(1000),
                            ])
                            ->columns(2)
                            ->orderColumn('sort_order')
                            ->reorderable()
                            ->collapsible()
                            ->itemLabel(fn (array $state): string => filled($state['alt_text'] ?? null) ? (string) $state['alt_text'] : 'Foto')
                            ->minItems(fn (Get $get): int => static::isPublishing($get) ? 1 : 0)
                            ->validationMessages([
                                'min' => 'Tambahkan minimal satu foto sebelum galeri diterbitkan.',
                            ])
                            ->addActionLabel('Tambah foto'),
                    ])
                    ->columnSpanFull(),
                Section::make('3. Penayangan')
                    ->schema([
                        Select::make('status')
                            ->label('Status')
                            ->options(CmsPublicationStatus::class)
                            ->required()
                            ->default(CmsPublicationStatus::Draft)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->helperText('Hanya galeri berstatus Terbit yang tampil di halaman publik SSB.'),
                        DateTimePicker::make('published_at')
                            ->label('Jadwal terbit (opsional)')
                            ->timezone(fn (): string => TenantTimezone::forUser(auth()->user()))
                            ->helperText('Kosongkan untuk langsung tayang.')
                            ->seconds(false)
                            ->visible(fn (Get $get): bool => static::isPublishing($get)),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
                Section::make('Pengaturan lanjutan')
                    ->schema([
                        TextInput::make('slug')
                            ->label('Slug')
                            ->helperText('Penanda unik galeri, terisi otomatis dari judul.')
                            ->required()
                            ->maxLength(220)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->disabled(fn (?Gallery $record): bool => $record?->status === CmsPublicationStatus::Published)
                            ->rules(fn (?Gallery $record): array => [
                                Rule::unique('galleries', 'slug')
                                    ->where('tenant_id', auth()->user()?->tenant_id)
                                    ->ignore($record?->getKey()),
                            ]),
                    ])
                    ->collapsed()
                    ->columnSpanFull(),
            ]);
    }

    private static function isPublishing(Get $get): bool
    {
        $status = $get('status');

        return $status === CmsPublicationStatus::Published || $status === CmsPublicationStatus::Published->value;
    }

    private static function availableSlug(?string $title, ?Gallery $record): string
    {
        if (blank($title)) {
            return '';
        }

        $base = rtrim(Str::substr(Str::slug($title) ?: 'galeri', 0, 210), '-');
        $slug = $base;
        $suffix = 2;

        while (Gallery::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('slug', $slug)
            ->when($record !== null, fn ($query) => $query->whereKeyNot($record->getKey()))
            ->exists()) {
            $slug = $base . '-' . $suffix++;
        }

        return $slug;
    }

    private static function photoUrl(?Model $record): ?string
    {
        if (! $record instanceof GalleryItem || ! $record->exists) {
            return null;
        }

        return $record->getFirstMediaUrl('image') ?: null;
    }
}
