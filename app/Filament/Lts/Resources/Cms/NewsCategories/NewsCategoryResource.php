<?php

namespace App\Filament\Lts\Resources\Cms\NewsCategories;

use App\Filament\Lts\Resources\Cms\CmsResource;
use App\Filament\Lts\Resources\Cms\NewsCategories\Pages\CreateNewsCategory;
use App\Filament\Lts\Resources\Cms\NewsCategories\Pages\EditNewsCategory;
use App\Filament\Lts\Resources\Cms\NewsCategories\Pages\ListNewsCategories;
use App\Models\NewsCategory;
use App\Support\CmsSlugGenerator;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NewsCategoryResource extends CmsResource
{
    protected static ?string $model = NewsCategory::class;

    protected static ?string $viewPermission = 'cms.view';

    protected static ?string $managePermission = 'cms.news.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $navigationLabel = 'Kategori Berita';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'kategori berita';

    protected static ?string $pluralModelLabel = 'kategori berita';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Section::make('Kategori')->schema([
            TextInput::make('name')->label('Nama kategori')->required()->maxLength(150)->live(onBlur: true)
                ->afterStateUpdated(fn (Set $set, ?string $state, ?NewsCategory $record) => $record === null ? $set('slug', app(CmsSlugGenerator::class)->generateUnique(new NewsCategory, $state ?? '')) : null),
            TextInput::make('slug')->label('Slug')->required()->maxLength(220)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true),
            Textarea::make('description')->label('Deskripsi')->rows(3)->maxLength(2000),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ])->columns(2)]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('articles_count')->label('Berita terkait')->sortable(),
            TextColumn::make('is_active')->label('Status')->badge()->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')->color(fn (bool $state): string => $state ? 'success' : 'gray'),
        ])->recordActions([
            EditAction::make()->visible(fn (NewsCategory $record): bool => static::canEdit($record)),
            DeleteAction::make()->label('Hapus')
                ->visible(fn (NewsCategory $record): bool => static::canDelete($record))
                ->disabled(fn (NewsCategory $record): bool => static::isDeleteBlocked($record))
                ->tooltip(fn (NewsCategory $record): ?string => static::deleteBlockerDescription($record) ?? 'Hapus kategori berita.'),
        ])
            ->emptyStateHeading('Belum ada kategori berita')->defaultSort('name');
    }

    public static function deleteBlockerDescription(NewsCategory $record): ?string
    {
        $articleCount = (int) ($record->getAttribute('articles_count') ?? $record->articles()->count());

        if ($articleCount === 0) {
            return null;
        }

        return 'Tidak dapat dihapus karena masih digunakan oleh ' . $articleCount . ' berita.';
    }

    public static function isDeleteBlocked(NewsCategory $record): bool
    {
        return static::deleteBlockerDescription($record) !== null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNewsCategories::route('/'),
            'create' => CreateNewsCategory::route('/create'),
            'edit' => EditNewsCategory::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('articles');
    }
}
