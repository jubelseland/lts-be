<?php

namespace App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Pages\CreatePlayerTransfer;
use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Pages\ListPlayerTransfers;
use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Pages\ViewPlayerTransfer;
use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Schemas\PlayerTransferForm;
use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Schemas\PlayerTransferInfolist;
use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Tables\PlayerTransfersTable;
use App\Models\PlayerTransfer;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PlayerTransferResource extends LtsResource
{
    protected static ?string $slug = 'player-transfers';

    protected static ?string $model = PlayerTransfer::class;

    protected static ?string $viewPermission = 'players.view';

    protected static ?string $managePermission = 'players.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string | UnitEnum | null $navigationGroup = 'Klub & Pemain';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Transfer Pemain';

    protected static ?string $modelLabel = 'transfer pemain';

    protected static ?string $pluralModelLabel = 'transfer pemain';

    public static function form(Schema $schema): Schema
    {
        return PlayerTransferForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PlayerTransferInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PlayerTransfersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlayerTransfers::route('/'),
            'create' => CreatePlayerTransfer::route('/create'),
            'view' => ViewPlayerTransfer::route('/{record}'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'player', 'fromMembership.club', 'toClub', 'requester', 'reviewer', 'canceller', 'resultingMembership.club',
        ]);
    }
}
