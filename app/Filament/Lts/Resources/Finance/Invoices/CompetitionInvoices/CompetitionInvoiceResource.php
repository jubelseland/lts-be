<?php

namespace App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices;

use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Pages\CreateCompetitionInvoice;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Pages\ListCompetitionInvoices;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Pages\ViewCompetitionInvoice;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\RelationManagers\PaymentsRelationManager;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Schemas\CompetitionInvoiceForm;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Schemas\CompetitionInvoiceInfolist;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Tables\CompetitionInvoicesTable;
use App\Filament\Lts\Resources\LtsResource;
use App\Models\CompetitionInvoice;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CompetitionInvoiceResource extends LtsResource
{
    protected static ?string $model = CompetitionInvoice::class;

    protected static ?string $viewPermission = 'competition-finance.view';

    protected static ?string $managePermission = 'competition-finance.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan Kompetisi';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Tagihan Pendaftaran';

    protected static ?string $modelLabel = 'tagihan pendaftaran';

    protected static ?string $pluralModelLabel = 'tagihan pendaftaran';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedDocumentText;

    public static function form(Schema $schema): Schema
    {
        return CompetitionInvoiceForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CompetitionInvoiceInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompetitionInvoicesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [PaymentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompetitionInvoices::route('/'),
            'create' => CreateCompetitionInvoice::route('/create'),
            'view' => ViewCompetitionInvoice::route('/{record}'),
        ];
    }

    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && ! CompetitionEntryResource::canViewAny();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['entry.category.competition', 'entry.tenant', 'entry.tournamentTeam', 'payments']);
    }
}
