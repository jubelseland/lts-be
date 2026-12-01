<?php

namespace App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses;

use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Pages\CreateCompetitionExpense;
use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Pages\ListCompetitionExpenses;
use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Schemas\CompetitionExpenseForm;
use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Tables\CompetitionExpensesTable;
use App\Filament\Lts\Resources\LtsResource;
use App\Models\CompetitionExpense;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CompetitionExpenseResource extends LtsResource
{
    protected static ?string $model = CompetitionExpense::class;

    protected static ?string $viewPermission = 'competition-finance.view';

    protected static ?string $managePermission = 'competition-finance.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan Kompetisi';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Pengeluaran';

    protected static ?string $modelLabel = 'pengeluaran';

    protected static ?string $pluralModelLabel = 'pengeluaran';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBanknotes;

    public static function form(Schema $schema): Schema
    {
        return CompetitionExpenseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompetitionExpensesTable::configure($table);
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompetitionExpenses::route('/'),
            'create' => CreateCompetitionExpense::route('/create'),
        ];
    }
}
