<?php

namespace App\Filament\Lts\Resources\Cms\Pages;

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\CmsResource;
use App\Filament\Lts\Resources\Cms\Pages\Pages\CreatePage;
use App\Filament\Lts\Resources\Cms\Pages\Pages\EditPage;
use App\Filament\Lts\Resources\Cms\Pages\Pages\ListPages;
use App\Filament\Lts\Resources\Cms\Tables\CmsTableFilters;
use App\Models\Page;
use App\Rules\ReservedCmsPageSlug;
use App\Support\CmsSlugGenerator;
use App\Support\RichEditorStorage;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Livewire\Component;

class PageResource extends CmsResource
{
    protected static ?string $model = Page::class;

    protected static ?string $viewPermission = 'cms.view';

    protected static ?string $managePermission = 'cms.pages.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Halaman';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'halaman';

    protected static ?string $pluralModelLabel = 'halaman';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Pengaturan halaman')
                ->contained(false)
                ->columnSpanFull()
                ->persistTabInQueryString('halaman')
                ->tabs([
                    Tab::make('Konten halaman')->schema([
                        Section::make('Informasi halaman')
                            ->description('Judul dan ringkasan tampil di halaman publik. Metadata SEO dibuat otomatis dari informasi ini.')
                            ->schema([
                                TextInput::make('title')->label('Judul halaman')->required()->maxLength(220)->live(onBlur: true)
                                    ->afterStateUpdated(fn (Set $set, ?string $state, string $operation, Component $livewire) => $operation === 'create' ? $set('slug', app(CmsSlugGenerator::class)->generateUnique(static::workingPage($livewire) ?? new Page, $state ?? '')) : null),
                                TextInput::make('slug')->label('URL halaman')->required()->maxLength(220)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignorable: fn (?Page $record, Component $livewire): ?Page => $record ?? static::workingPage($livewire))->rules([new ReservedCmsPageSlug])->live(onBlur: true)
                                    ->disabled(fn (?Page $record): bool => $record?->status === CmsPublicationStatus::Published),
                                Textarea::make('excerpt')->label('Ringkasan')->rows(3)->maxLength(1000)->live(onBlur: true)->columnSpanFull(),
                            ])->columns(2)->columnSpanFull(),
                        Section::make('Isi halaman')
                            ->description('Susun konten halaman. Perubahan disimpan otomatis sebagai draft.')
                            ->schema([
                                RichEditorStorage::configure(
                                    RichEditor::make('content')->label('Isi halaman')->json()->required()->resizableImages()->live(onBlur: true)->columnSpanFull(),
                                    'rich-editor/cms-pages',
                                    'Gambar isi halaman bebas rasio, ditampilkan utuh, dan ukurannya dapat diubah di editor.',
                                ),
                            ])->columns(1)->columnSpanFull(),
                    ]),
                    Tab::make('Publikasi')->schema([
                        Section::make('Jadwal tayang')
                            ->description('Halaman baru tersimpan sebagai draft. Terbitkan langsung atau isi jadwal untuk menayangkannya kemudian. SEO dibuat otomatis dari judul, ringkasan, dan isi halaman.')
                            ->schema([
                                DateTimePicker::make('published_at')->label('Jadwal terbit (WIB)')->seconds(false)->timezone(TenantTimezone::DEFAULT)->live()
                                    ->helperText('Kosongkan untuk menerbitkan langsung saat tombol Terbitkan digunakan. Waktu dalam WIB.'),
                            ])->columns(1)->columnSpanFull(),
                    ]),
                ]),
        ]);
    }

    /**
     * The draft that autosave already stored while the create form is still open.
     */
    public static function workingPage(Component $livewire): ?Page
    {
        return $livewire instanceof CreatePage && $livewire->record instanceof Page ? $livewire->record : null;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Judul')->searchable()->sortable()->wrap(),
            TextColumn::make('slug')->searchable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('status')->badge()
                ->formatStateUsing(fn (CmsPublicationStatus $state, Page $record): string => $state === CmsPublicationStatus::Published && $record->published_at?->isFuture() ? 'Terjadwal' : $state->getLabel())
                ->color(fn (CmsPublicationStatus $state, Page $record): string => $state === CmsPublicationStatus::Published && $record->published_at?->isFuture() ? 'warning' : $state->getColor()),
            TextColumn::make('published_at')->label('Jadwal terbit (WIB)')->dateTime(timezone: TenantTimezone::DEFAULT)->sortable(),
        ])->filters([
            CmsTableFilters::publicationState(),
            CmsTableFilters::dateRange('published_between', 'published_at', 'Terbit'),
        ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->persistFiltersInSession()
            ->recordActions([
                EditAction::make()->visible(fn (Page $record): bool => static::canEdit($record)),
                DeleteAction::make()->label('Hapus')->visible(fn (Page $record): bool => static::canDelete($record)),
            ])
            ->emptyStateHeading('Belum ada halaman CMS')->emptyStateDescription('Buat halaman untuk konten informasional.')->defaultSort('updated_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'create' => CreatePage::route('/create'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }
}
