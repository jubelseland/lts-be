<?php

namespace App\Filament\App\Resources\Squads\RelationManagers;

use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\User;
use App\Services\SquadProgressionService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProgressionRulesRelationManager extends RelationManager
{
    protected static string $relationship = 'progressionRulesFrom';

    protected static ?string $title = 'Jalur Kenaikan';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof Squad
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('squad.progression.manage'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        $fromSquad = $this->getOwnerRecord();

        return $table
            ->columns([
                TextColumn::make('toSquad.name')->label('Tim tujuan'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('addRule')
                    ->label('Tambah jalur kenaikan')
                    ->schema($this->formComponents())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (array $data) use ($fromSquad): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $fromSquad instanceof Squad, 403);

                        app(SquadProgressionService::class)->save($user, $fromSquad, $data);
                    }),
            ])
            ->recordActions([
                Action::make('editRule')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit jalur kenaikan')
                    ->schema($this->formComponents())
                    ->fillForm(fn (SquadProgressionRule $record): array => $record->toArray())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (SquadProgressionRule $record, array $data) use ($fromSquad): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $fromSquad instanceof Squad, 403);

                        app(SquadProgressionService::class)->save($user, $fromSquad, $data, $record);
                    }),
                Action::make('deleteRule')
                    ->label('Hapus')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus jalur kenaikan')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (SquadProgressionRule $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        app(SquadProgressionService::class)->delete($user, $record);
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(): array
    {
        return [
            Select::make('to_squad_id')
                ->label('Tim tujuan')
                ->options(function (): array {
                    $fromSquad = $this->getOwnerRecord();
                    $fromAge = $fromSquad instanceof Squad ? $fromSquad->ageClass?->age : null;

                    return Squad::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->when($fromAge !== null, fn (Builder $query): Builder => $query->whereHas('ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('age', $fromAge + 1)))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all();
                })
                ->searchable()
                ->preload()
                ->required(),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ];
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('squad.progression.manage'));
    }
}
