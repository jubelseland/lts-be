<?php

namespace App\Filament\Lts\Resources\Cms\NewsArticles;

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\CmsResource;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\CreateNewsArticle;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\EditNewsArticle;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\ListNewsArticles;
use App\Filament\Lts\Resources\Cms\Tables\CmsTableFilters;
use App\Models\NewsArticle;
use App\Support\CmsImageUpload;
use App\Support\CmsSlugGenerator;
use App\Support\RichEditorStorage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NewsArticleResource extends CmsResource
{
    protected static ?string $model = NewsArticle::class;

    protected static ?string $viewPermission = 'cms.view';

    protected static ?string $managePermission = 'cms.news.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Berita';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'berita';

    protected static ?string $pluralModelLabel = 'berita';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Data berita')
                ->contained(false)
                ->columnSpanFull()
                ->persistTabInQueryString('berita')
                ->tabs([
                    Tab::make('Konten artikel')->schema([
                        Section::make('Informasi artikel')
                            ->description('Judul dan ringkasan tampil pada bagian atas artikel dan kartu berita.')
                            ->schema([
                                Select::make('news_category_id')->label('Kategori')->relationship(
                                    'category',
                                    'name',
                                    modifyQueryUsing: fn (Builder $query, Get $get): Builder => $query->where('is_active', true)
                                        ->orWhereKey($get('news_category_id')),
                                )->searchable()->preload()->required()->live(),
                                TextInput::make('slug')->label('Slug')->required()->maxLength(220)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignorable: fn (?NewsArticle $record): ?NewsArticle => $record)->live(onBlur: true)
                                    ->disabled(fn (?NewsArticle $record): bool => $record?->status === CmsPublicationStatus::Published),
                                TextInput::make('title')->label('Judul berita')->required()->maxLength(220)->live(onBlur: true)->columnSpanFull()
                                    ->afterStateUpdated(fn (Set $set, ?string $state, ?NewsArticle $record, string $operation) => $operation === 'create' ? $set('slug', app(CmsSlugGenerator::class)->generateUnique($record ?? new NewsArticle, $state ?? '')) : null),
                                Textarea::make('excerpt')->label('Ringkasan')->rows(3)->maxLength(1000)->live(onBlur: true)->columnSpanFull(),
                            ])->columns(2)->columnSpanFull(),
                        Section::make('Gambar utama')
                            ->description('Gambar tampil utuh dengan rasio 16:9 seperti halaman berita.')
                            ->schema([
                                CmsImageUpload::configure(
                                    SpatieMediaLibraryFileUpload::make('hero'),
                                    aspectRatio: '16:9',
                                    guidance: 'Disarankan minimal 1600 × 900 piksel.',
                                )->label('Gambar utama')->collection('hero')->live()->columnSpanFull(),
                                TextInput::make('hero_alt_text')->label('Teks alternatif gambar')->maxLength(255)->live(onBlur: true),
                                Textarea::make('hero_caption')->label('Keterangan gambar')->rows(2)->maxLength(500)->live(onBlur: true),
                            ])->columns(2)->columnSpanFull(),
                        Section::make('Isi artikel')
                            ->description('Tambahkan bagian sesuai alur cerita. Judul bagian menjadi daftar isi otomatis.')
                            ->schema([
                                Repeater::make('content_sections')->label('Bagian artikel')->schema([
                                    TextInput::make('heading')->label('Judul bagian')->required()->maxLength(180)->live(onBlur: true),
                                    RichEditorStorage::configure(
                                        RichEditor::make('body')->label('Isi bagian')->json()->required()->resizableImages()->live(onBlur: true)->columnSpanFull(),
                                        'rich-editor/cms-news',
                                        'Gambar isi artikel bebas rasio, dikonversi ke WebP, dan ukurannya dapat diubah di editor.',
                                    ),
                                    Textarea::make('quote_text')->label('Kutipan pilihan (opsional)')->rows(3)->maxLength(1000)->live(onBlur: true),
                                    TextInput::make('quote_author')->label('Sumber kutipan')->maxLength(180)->live(onBlur: true)
                                        ->visible(fn (Get $get): bool => filled($get('quote_text'))),
                                ])->defaultItems(fn (?NewsArticle $record): int => $record === null ? 1 : 0)->addActionLabel('Tambah bagian artikel')->reorderable()->collapsible()->columnSpanFull(),
                                RichEditorStorage::configure(
                                    RichEditor::make('content')->label('Isi artikel lama')->json()->resizableImages()->live(onBlur: true)->columnSpanFull(),
                                    'rich-editor/cms-news',
                                    'Dipakai sebagai cadangan untuk artikel lama yang belum memiliki bagian terstruktur.',
                                )
                                    ->helperText('Artikel baru sebaiknya diisi melalui Bagian artikel di atas.')
                                    ->visible(fn (?NewsArticle $record): bool => $record !== null && blank($record->content_sections) && filled($record->content)),
                            ])->columns(1)->columnSpanFull(),
                    ]),
                    Tab::make('Penulis & tampilan')->schema([
                        Section::make('Identitas penulis')
                            ->description('Nama dan jabatan ini tampil pada halaman detail berita. Jika nama tampilan kosong, halaman memakai nama akun penulis.')
                            ->schema([
                                Select::make('author_id')->label('Akun penulis')->relationship('author', 'name')->searchable()->preload()->nullable()->live()
                                    ->helperText('Opsional. Dipakai sebagai sumber nama jika Nama penulis dikosongkan.'),
                                TextInput::make('author_display_name')->label('Nama penulis')->placeholder('Contoh: Tim Redaksi Liga TopSkor')->maxLength(180)->live(onBlur: true),
                                TextInput::make('author_role')->label('Jabatan atau tim')->placeholder('Contoh: Departemen Kepelatihan')->maxLength(180)->live(onBlur: true),
                                CmsImageUpload::configure(
                                    SpatieMediaLibraryFileUpload::make('author_avatar'),
                                    guidance: 'Foto profil opsional yang tampil di samping identitas penulis.',
                                )->label('Foto penulis')->collection('author-avatar')->live(),
                            ])->columns(2)->columnSpanFull(),
                        Section::make('Sorotan artikel')
                            ->description('Statistik dan poin utama tampil sebagai ringkasan visual di artikel. Bagian ini opsional.')
                            ->schema([
                                Repeater::make('stats')->label('Statistik atau fakta singkat')->schema([
                                    TextInput::make('value')->label('Nilai')->required()->maxLength(80),
                                    TextInput::make('label')->label('Keterangan')->required()->maxLength(100),
                                ])->columns(2)->defaultItems(0)->maxItems(4)->addActionLabel('Tambah statistik')->reorderable()->collapsible()->live()->columnSpanFull(),
                                Repeater::make('key_takeaways')->label('Poin utama')->simple(
                                    TextInput::make('point')->label('Poin')->required()->maxLength(500),
                                )->defaultItems(0)->maxItems(8)->addActionLabel('Tambah poin')->reorderable()->live()->columnSpanFull(),
                                TagsInput::make('tags')->label('Topik dan kata kunci')->placeholder('Ketik kata kunci lalu tekan Enter')->separator(',')->live()->columnSpanFull(),
                            ])->columns(1)->columnSpanFull(),
                    ]),
                    Tab::make('Publikasi')->schema([
                        Section::make('Pengaturan publikasi')
                            ->description('Draft tidak tampil untuk publik. Metadata SEO dibuat otomatis dari judul, ringkasan, dan isi berita. Isi jadwal hanya jika ingin menerbitkan berita nanti.')
                            ->schema([
                                DateTimePicker::make('published_at')->label('Jadwal terbit')->seconds(false)->live()
                                    ->helperText('Kosongkan untuk menerbitkan langsung saat tombol Terbitkan digunakan.'),
                            ])->columns(1)->columnSpanFull(),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Judul')->searchable()->sortable()->wrap(),
            TextColumn::make('slug')->label('Slug')->searchable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('category.name')->label('Kategori')->sortable(),
            TextColumn::make('status')->badge()
                ->formatStateUsing(fn (CmsPublicationStatus $state, NewsArticle $record): string => $state === CmsPublicationStatus::Published && $record->published_at?->isFuture() ? 'Terjadwal' : $state->getLabel())
                ->color(fn (CmsPublicationStatus $state, NewsArticle $record): string => $state === CmsPublicationStatus::Published && $record->published_at?->isFuture() ? 'warning' : $state->getColor()),
            TextColumn::make('published_at')->label('Jadwal terbit')->dateTime()->sortable(),
            TextColumn::make('author.name')->label('Penulis')->placeholder('—'),
        ])->filters([
            CmsTableFilters::publicationState(),
            SelectFilter::make('news_category_id')->label('Kategori')->relationship('category', 'name')->preload(),
            SelectFilter::make('author_id')->label('Penulis')->relationship('author', 'name')->searchable()->preload(),
            CmsTableFilters::dateRange('published_between', 'published_at', 'Terbit'),
        ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'xl' => 4])
            ->persistFiltersInSession()
            ->recordActions([
                EditAction::make()->visible(fn (NewsArticle $record): bool => static::canEdit($record)),
                DeleteAction::make()->label('Hapus')->visible(fn (NewsArticle $record): bool => static::canDelete($record)),
            ])
            ->emptyStateHeading('Belum ada berita')->emptyStateDescription('Buat draf berita baru untuk mulai mengisi CMS.')->defaultSort('updated_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNewsArticles::route('/'),
            'create' => CreateNewsArticle::route('/create'),
            'edit' => EditNewsArticle::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['category', 'author']);
    }
}
