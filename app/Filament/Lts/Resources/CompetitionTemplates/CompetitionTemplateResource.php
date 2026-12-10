<?php

namespace App\Filament\Lts\Resources\CompetitionTemplates;

use App\Filament\Lts\Resources\CompetitionTemplates\Pages\ManageCompetitionTemplates;
use App\Filament\Lts\Resources\LtsResource;
use App\Models\CompetitionTemplate;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CompetitionTemplateResource extends LtsResource
{
    protected static ?string $slug = 'competition-templates';

    protected static ?string $model = CompetitionTemplate::class;

    protected static ?string $viewPermission = 'competitions.view';

    protected static ?string $managePermission = 'competitions.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Master Data Kompetisi';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Template Kompetisi';

    protected static ?string $modelLabel = 'template kompetisi';

    protected static ?string $pluralModelLabel = 'template kompetisi';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Template')->searchable()->sortable(),
                TextColumn::make('description')->label('Cara kerja')->wrap(),
                TextColumn::make('format')->label('Format')->formatStateUsing(fn ($state): string => $state?->getLabel() ?? '—')->badge(),
                TextColumn::make('categories_count')->label('Dipakai kelompok usia')->counts('categories'),
            ])
            ->recordActions([])
            ->emptyStateHeading('Template belum tersedia')
            ->emptyStateDescription('Jalankan seeder template kompetisi untuk menambahkan preset CUP dan Liga.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCompetitionTemplates::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_active', true);
    }
}
