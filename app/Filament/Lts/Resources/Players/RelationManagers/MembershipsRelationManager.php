<?php

namespace App\Filament\Lts\Resources\Players\RelationManagers;

use App\Models\Club;
use App\Models\Player;
use App\Models\PlayerClubMembership;
use App\Services\PlayerClubMembershipService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MembershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    public function isReadOnly(): bool
    {
        return ! auth('lts')->user()?->hasPermission('players.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('club_id')->label('Klub')->relationship('club', 'name', modifyQueryUsing: fn ($query) => $query->where('is_active', true))
                ->searchable()->required(),
            DatePicker::make('started_at')->label('Mulai bergabung')->native(false)->required(),
            Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('club.name')->label('Klub')->searchable()->sortable(),
            TextColumn::make('started_at')->label('Mulai')->date('d M Y')->sortable(),
            TextColumn::make('ended_at')->label('Selesai')->date('d M Y')->placeholder('Aktif'),
        ])->headerActions([
            CreateAction::make()->schema([
                Select::make('club_id')->label('Klub')->searchable()->required()
                    ->getSearchResultsUsing(fn (string $search): array => Club::query()->where('is_active', true)
                        ->where('name', 'like', '%' . addcslashes($search, '%_') . '%')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn (?string $value): ?string => $value ? Club::query()->whereKey($value)->value('name') : null),
                DatePicker::make('started_at')->label('Mulai bergabung')->native(false)->required(),
                Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(2000),
            ])->action(function (array $data, PlayerClubMembershipService $service): void {
                $player = $this->getOwnerRecord();
                abort_unless($player instanceof Player, 404);

                $service->start($player, Club::query()->whereKey($data['club_id'])->firstOrFail(), $data['started_at'], $data['notes'] ?? null);
            }),
        ])->recordActions([
            Action::make('correctDates')->label('Koreksi tanggal')->schema([
                DatePicker::make('started_at')->label('Mulai bergabung')->native(false)->required(),
                DatePicker::make('ended_at')->label('Tanggal akhir')->native(false),
                Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(2000),
            ])->fillForm(fn (PlayerClubMembership $record): array => [
                'started_at' => $record->started_at->toDateString(),
                'ended_at' => $record->ended_at?->toDateString(),
                'notes' => $record->notes,
            ])->action(fn (PlayerClubMembership $record, array $data, PlayerClubMembershipService $service) => $service->correctDates(
                $record,
                $data['started_at'],
                $data['ended_at'] ?? null,
                $data['notes'] ?? null,
            )),
            Action::make('endMembership')->label('Akhiri keanggotaan')->color('warning')->schema([
                DatePicker::make('ended_at')->label('Tanggal akhir')->native(false)->required(),
            ])->visible(fn (PlayerClubMembership $record): bool => $record->ended_at === null)
                ->action(fn (PlayerClubMembership $record, array $data, PlayerClubMembershipService $service) => $service->end($record, $data['ended_at'])),
        ])->defaultSort('started_at', 'desc')
            ->emptyStateHeading('Belum ada riwayat klub')
            ->emptyStateDescription('Catat klub pemain dengan rentang tanggal yang tidak bertumpang tindih.');
    }
}
