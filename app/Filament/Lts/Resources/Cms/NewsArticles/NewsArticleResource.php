<?php

namespace App\Filament\Lts\Resources\Cms\NewsArticles;

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\CmsResource;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\CreateNewsArticle;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\EditNewsArticle;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\ListNewsArticles;
use App\Filament\Lts\Resources\Cms\NewsCategories\NewsCategoryResource;
use App\Filament\Lts\Resources\Cms\Tables\CmsTableFilters;
use App\Models\NewsArticle;
use App\Support\CmsImageUpload;
use App\Support\CmsSlugGenerator;
use App\Support\NewsArticleLimits;
use App\Support\RichDocumentText;
use App\Support\RichEditorStorage;
use App\Support\TenantTimezone;
use BackedEnum;
use Closure;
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
use Filament\Schemas\Components\Callout;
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
use Livewire\Component;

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
            Callout::make('Cara mengisi berita')
                ->description('Isi judul, kategori, dan minimal satu bagian artikel. Gambar, penulis, dan sorotan bersifat opsional. Perubahan tersimpan otomatis sebagai draf dan baru tampil di publik setelah Anda menekan Terbitkan.')
                ->info()
                ->icon(Heroicon::OutlinedInformationCircle)
                ->visible(fn (string $operation): bool => $operation === 'create')
                ->columnSpanFull(),
            Callout::make(fn (?NewsArticle $record): string => static::statusSummary($record)['heading'])
                ->description(fn (?NewsArticle $record): string => static::statusSummary($record)['description'])
                ->color(fn (?NewsArticle $record): string => static::statusSummary($record)['color'])
                ->visible(fn (string $operation): bool => $operation === 'edit')
                ->columnSpanFull(),
            Tabs::make('Data berita')
                ->contained(false)
                ->columnSpanFull()
                ->persistTabInQueryString('berita')
                ->tabs([
                    Tab::make('1. Tulis berita')->icon(Heroicon::OutlinedDocumentText)->schema([
                        Section::make('Informasi berita')
                            ->description('Bagian ini tampil paling atas di halaman berita dan pada kartu berita.')
                            ->schema([
                                TextInput::make('title')->label('Judul berita')->trim()->required()->maxLength(NewsArticleLimits::TITLE)->live(onBlur: true)->columnSpanFull()
                                    ->placeholder('Contoh: Pekan Pembuka Kompetisi U-13 Resmi Dimulai')
                                    ->afterStateUpdated(fn (Set $set, ?string $state, ?NewsArticle $record, Component $livewire, string $operation) => $operation === 'create' ? $set('slug', app(CmsSlugGenerator::class)->generateUnique(static::workingArticle($record, $livewire) ?? new NewsArticle, $state ?? '')) : null),
                                Select::make('news_category_id')->label('Kategori')->relationship(
                                    'category',
                                    'name',
                                    modifyQueryUsing: fn (Builder $query, ?NewsArticle $record): Builder => $query->where(
                                        fn (Builder $categories): Builder => $categories->where('is_active', true)->orWhereKey($record?->news_category_id),
                                    ),
                                )->searchable()->preload()->required()->live()
                                    ->placeholder('Pilih kategori')
                                    ->createOptionForm(fn (): ?array => NewsCategoryResource::canCreate() ? NewsCategoryResource::quickCreateFormComponents() : null)
                                    ->createOptionUsing(fn (array $data): string => NewsCategoryResource::createFromQuickForm($data))
                                    ->createOptionModalHeading('Tambah kategori berita')
                                    ->helperText('Pilih kelompok berita ini. Tidak ada yang cocok? Klik tanda + untuk menambah kategori baru.'),
                                TextInput::make('slug')->label('Alamat berita')->trim()->required()->maxLength(NewsArticleLimits::SLUG)
                                    ->prefix('/news/')
                                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                                    ->validationMessages(['regex' => 'Alamat hanya boleh berisi huruf kecil, angka, dan tanda hubung (contoh: pekan-pembuka-u13).'])
                                    ->unique(ignorable: fn (?NewsArticle $record, Component $livewire): ?NewsArticle => static::workingArticle($record, $livewire))->live(onBlur: true)
                                    ->helperText(fn (?NewsArticle $record): string => $record?->status === CmsPublicationStatus::Published
                                        ? 'Terkunci karena berita sudah terbit, agar tautan yang sudah dibagikan tetap berfungsi.'
                                        : 'Terisi otomatis dari judul. Ubah hanya jika perlu; tidak bisa diubah setelah terbit.')
                                    ->disabled(fn (?NewsArticle $record): bool => $record?->status === CmsPublicationStatus::Published),
                                Textarea::make('excerpt')->label('Ringkasan (opsional)')->trim()->rows(3)->maxLength(NewsArticleLimits::EXCERPT)->live(onBlur: true)->columnSpanFull()
                                    ->placeholder('Satu atau dua kalimat yang merangkum isi berita.')
                                    ->helperText('Tampil di kartu berita dan hasil pencarian. Jika kosong, diambil otomatis dari isi berita.'),
                            ])->columns(2)->columnSpanFull(),
                        Section::make('Gambar utama (opsional)')
                            ->description('Foto yang tampil besar di bagian atas berita, dengan rasio 16:9.')
                            ->schema([
                                CmsImageUpload::configure(
                                    SpatieMediaLibraryFileUpload::make('hero'),
                                    aspectRatio: '16:9',
                                    guidance: 'Disarankan minimal 1600 × 900 piksel.',
                                )->label('Gambar utama')->collection('hero')->live()->columnSpanFull(),
                                TextInput::make('hero_alt_text')->label('Deskripsi gambar')->trim()->maxLength(NewsArticleLimits::HERO_ALT_TEXT)->live(onBlur: true)
                                    ->required(fn (Get $get): bool => filled($get('hero')))
                                    ->placeholder('Contoh: Pemain berseragam biru merayakan gol')
                                    ->helperText('Wajib jika ada gambar. Menjelaskan isi gambar untuk pembaca layar dan mesin pencari.'),
                                Textarea::make('hero_caption')->label('Keterangan gambar (opsional)')->trim()->rows(2)->maxLength(NewsArticleLimits::HERO_CAPTION)->live(onBlur: true)
                                    ->placeholder('Contoh: Laga pembuka di Stadion Kota, Sabtu pagi')
                                    ->helperText('Tampil sebagai teks kecil di bawah gambar.'),
                            ])->columns(2)->columnSpanFull(),
                        Section::make('Isi berita')
                            ->description('Susun berita per bagian. Setiap bagian punya sub-judul dan isi; sub-judul otomatis menjadi daftar isi.')
                            ->schema([
                                Repeater::make('content_sections')->label('Bagian berita')->schema([
                                    TextInput::make('heading')->label('Sub-judul bagian')->trim()->required()->maxLength(NewsArticleLimits::SECTION_HEADING)->live(onBlur: true)
                                        ->placeholder('Contoh: Jadwal laga pembuka'),
                                    RichEditorStorage::configure(
                                        RichEditor::make('body')->label('Isi bagian')->json()->required()
                                            ->rules([static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                                                if (! is_array($value) || ! RichDocumentText::has($value)) {
                                                    $fail('Isi bagian wajib diisi.');
                                                }
                                            }])
                                            ->resizableImages()->live(onBlur: true)->columnSpanFull(),
                                        'rich-editor/cms-news',
                                        'Gambar di dalam isi bebas rasio dan dikonversi ke WebP.',
                                    ),
                                    Textarea::make('quote_text')->label('Kutipan pilihan (opsional)')->trim()->rows(3)->maxLength(NewsArticleLimits::QUOTE_TEXT)->live(onBlur: true)
                                        ->helperText('Kalimat menonjol yang tampil dalam kotak kutipan di bawah isi bagian ini.'),
                                    TextInput::make('quote_author')->label('Sumber kutipan')->trim()->maxLength(NewsArticleLimits::QUOTE_AUTHOR)->live(onBlur: true)
                                        ->placeholder('Contoh: Pelatih Tim U-13')
                                        ->visible(fn (Get $get): bool => filled($get('quote_text'))),
                                ])->itemLabel(fn (array $state): ?string => filled($state['heading'] ?? null) ? $state['heading'] : 'Bagian baru')
                                    ->defaultItems(fn (?NewsArticle $record): int => $record === null ? 1 : 0)->maxItems(NewsArticleLimits::SECTIONS)
                                    ->addActionLabel('Tambah bagian berita')->reorderable()->collapsible()->columnSpanFull(),
                                RichEditorStorage::configure(
                                    RichEditor::make('content')->label('Isi artikel lama')->json()->resizableImages()->live(onBlur: true)->columnSpanFull(),
                                    'rich-editor/cms-news',
                                    'Dipakai sebagai cadangan untuk artikel lama yang belum memiliki bagian terstruktur.',
                                )
                                    ->helperText('Artikel baru sebaiknya diisi melalui Bagian berita di atas.')
                                    ->visible(fn (?NewsArticle $record): bool => $record !== null && blank($record->content_sections) && filled($record->content)),
                            ])->columns(1)->columnSpanFull(),
                    ]),
                    Tab::make('2. Penulis & sorotan (opsional)')->icon(Heroicon::OutlinedUser)->schema([
                        Section::make('Penulis')
                            ->description('Ditampilkan di halaman berita. Boleh dibiarkan seperti bawaan.')
                            ->schema([
                                Select::make('author_id')->label('Akun penulis')->relationship('author', 'name')->searchable()->preload()->nullable()->live()
                                    ->default(fn (): string | int | null => auth('lts')->id())
                                    ->rule('exists:lts_users,id')
                                    ->placeholder('Pilih akun penulis')
                                    ->helperText('Akun staf yang menulis berita. Bawaan: akun Anda.'),
                                TextInput::make('author_display_name')->label('Nama tampilan (opsional)')->trim()->placeholder('Contoh: Tim Redaksi Liga TopSkor')->maxLength(NewsArticleLimits::AUTHOR_NAME)->live(onBlur: true)
                                    ->helperText('Isi jika ingin nama yang tampil berbeda dari nama akun. Kosong = memakai nama akun.'),
                                TextInput::make('author_role')->label('Jabatan atau tim (opsional)')->trim()->placeholder('Contoh: Departemen Kepelatihan')->maxLength(NewsArticleLimits::AUTHOR_ROLE)->live(onBlur: true),
                                CmsImageUpload::configure(
                                    SpatieMediaLibraryFileUpload::make('author_avatar'),
                                    guidance: 'Foto profil yang tampil di samping nama penulis.',
                                )->label('Foto penulis (opsional)')->collection('author-avatar')->live(),
                            ])->columns(2)->columnSpanFull(),
                        Section::make('Sorotan berita')
                            ->description('Ringkasan visual di dalam berita. Semua bagian ini boleh dikosongkan.')
                            ->schema([
                                Repeater::make('stats')->label('Angka sorotan')->schema([
                                    TextInput::make('value')->label('Angka atau nilai')->trim()->required()->maxLength(NewsArticleLimits::STAT_VALUE)->placeholder('Contoh: 24'),
                                    TextInput::make('label')->label('Keterangan')->trim()->required()->maxLength(NewsArticleLimits::STAT_LABEL)->placeholder('Contoh: Tim peserta'),
                                ])->columns(2)->defaultItems(0)->maxItems(NewsArticleLimits::STATS)->addActionLabel('Tambah angka sorotan')->reorderable()->collapsible()->live()->columnSpanFull()
                                    ->helperText('Fakta singkat berupa angka, maksimal ' . NewsArticleLimits::STATS . '.'),
                                Repeater::make('key_takeaways')->label('Poin penting')->simple(
                                    TextInput::make('point')->label('Poin')->trim()->required()->maxLength(NewsArticleLimits::TAKEAWAY)->placeholder('Contoh: Kompetisi dimulai Sabtu pekan depan'),
                                )->defaultItems(0)->maxItems(NewsArticleLimits::TAKEAWAYS)->addActionLabel('Tambah poin penting')->reorderable()->live()->columnSpanFull()
                                    ->helperText('Rangkuman singkat yang tampil di kotak "Poin penting", maksimal ' . NewsArticleLimits::TAKEAWAYS . '.'),
                                TagsInput::make('tags')->label('Kata kunci')->placeholder('Ketik kata kunci lalu tekan Enter')
                                    ->rule('max:' . NewsArticleLimits::TAGS)->nestedRecursiveRules(['string', 'max:' . NewsArticleLimits::TAG])
                                    ->validationMessages(['max' => 'Maksimal ' . NewsArticleLimits::TAGS . ' kata kunci, masing-masing ' . NewsArticleLimits::TAG . ' karakter.'])
                                    ->helperText('Topik berita, misalnya "u13" atau "liga". Maksimal ' . NewsArticleLimits::TAGS . ' kata kunci.')->live()->columnSpanFull(),
                            ])->columns(1)->columnSpanFull(),
                    ]),
                    Tab::make('3. Jadwal terbit')->icon(Heroicon::OutlinedCalendarDays)->schema([
                        Section::make('Jadwal terbit')
                            ->description('Berita tidak tampil untuk publik sebelum Anda menekan Terbitkan di bagian atas halaman edit.')
                            ->schema([
                                DateTimePicker::make('published_at')->label('Tanggal & jam terbit (WIB)')->seconds(false)->live()
                                    ->timezone(TenantTimezone::DEFAULT)
                                    ->required(fn (?NewsArticle $record): bool => $record?->status === CmsPublicationStatus::Published)
                                    ->helperText(fn (?NewsArticle $record): string => $record?->status === CmsPublicationStatus::Published
                                        ? 'Berita sudah terbit, tanggal terbit tidak boleh dikosongkan.'
                                        : 'Opsional. Kosongkan untuk terbit langsung saat Terbitkan ditekan, atau isi untuk menjadwalkan terbit nanti. Waktu dalam WIB.'),
                            ])->columns(1)->columnSpanFull(),
                    ]),
                ]),
        ]);
    }

    /**
     * The article being edited, or the draft that autosave already created on the create page.
     */
    public static function workingArticle(?NewsArticle $record, Component $livewire): ?NewsArticle
    {
        if ($record instanceof NewsArticle) {
            return $record;
        }

        return $livewire instanceof CreateNewsArticle && $livewire->record instanceof NewsArticle ? $livewire->record : null;
    }

    /** @return array{heading: string, description: string, color: string} */
    public static function statusSummary(?NewsArticle $record): array
    {
        if ($record === null) {
            return ['heading' => 'Draf baru', 'description' => 'Belum disimpan.', 'color' => 'gray'];
        }

        return match (true) {
            $record->status === CmsPublicationStatus::Published && $record->published_at?->isFuture() => [
                'heading' => 'Status: Terjadwal',
                'description' => 'Berita akan tampil untuk publik pada ' . $record->published_at->setTimezone(TenantTimezone::DEFAULT)->translatedFormat('d F Y, H:i') . ' WIB.',
                'color' => 'warning',
            ],
            $record->status === CmsPublicationStatus::Published => [
                'heading' => 'Status: Sudah terbit',
                'description' => 'Berita tampil untuk publik. Perubahan baru tersimpan saat Anda menekan Simpan.',
                'color' => 'success',
            ],
            $record->status === CmsPublicationStatus::Archived => [
                'heading' => 'Status: Diarsipkan',
                'description' => 'Berita tidak tampil untuk publik. Tekan Terbitkan untuk menayangkannya kembali.',
                'color' => 'gray',
            ],
            default => [
                'heading' => 'Status: Draf',
                'description' => 'Berita belum tampil untuk publik. Perubahan tersimpan otomatis. Tekan Terbitkan di bagian atas jika sudah siap.',
                'color' => 'info',
            ],
        };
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
            TextColumn::make('published_at')->label('Jadwal terbit (WIB)')->dateTime(timezone: TenantTimezone::DEFAULT)->sortable(),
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
