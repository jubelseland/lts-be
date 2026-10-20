<?php

namespace App\Filament\App\Resources\TournamentTeams\RelationManagers;

use App\Models\Student;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TournamentRostersRelationManager extends RelationManager
{
    protected static string $relationship = 'rosters';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof TournamentTeam
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('tournament.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.name')->label('Siswa')->searchable()->sortable(),
                TextColumn::make('jersey_number')->label('Nomor punggung')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('position')->label('Posisi')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('assigned_at')->label('Ditambahkan')->dateTime()->timezone(fn (): string => TenantTimezone::forUser(auth()->user()))->toggleable(isToggledHiddenByDefault: true)->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->orderByDesc('assigned_at')->orderByDesc('id'))
            ->headerActions([
                Action::make('addRoster')
                    ->label('Tambah Roster')
                    ->schema($this->formComponents())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (array $data): void {
                        $user = auth()->user();
                        $team = $this->getOwnerRecord();
                        abort_unless($user instanceof User && $team instanceof TournamentTeam, 403);
                        abort_unless((string) $team->tenant_id === (string) $user->tenant_id, 404);
                        $student = Student::query()->where('tenant_id', $user->tenant_id)->whereKey($data['student_id'])->firstOrFail();

                        TournamentRoster::query()->create([
                            'tenant_id' => $user->tenant_id,
                            'tournament_team_id' => $team->id,
                            'student_id' => $student->id,
                            'jersey_number' => $data['jersey_number'] ?? null,
                            'position' => $data['position'] ?? null,
                            'assigned_by' => $user->id,
                            'assigned_at' => now(),
                            'notes' => $data['notes'] ?? null,
                        ]);
                        Notification::make()->success()->title('Siswa ditambahkan ke roster')->send();
                    }),
            ])
            ->recordActions([
                Action::make('removeRoster')
                    ->label('Hapus dari roster')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedUserMinus)
                    ->iconButton()
                    ->tooltip('Hapus dari roster')
                    ->requiresConfirmation()
                    ->visible(fn (TournamentRoster $record): bool => static::canManage() && (string) $record->tenant_id === (string) auth()->user()?->tenant_id)
                    ->action(function (TournamentRoster $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canManage(), 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404);
                        $record->delete();
                        Notification::make()->success()->title('Siswa dihapus dari roster')->send();
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(): array
    {
        return [
            Select::make('student_id')
                ->label('Siswa')
                ->options(fn (): array => Student::query()
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required(),
            TextInput::make('jersey_number')->label('Nomor punggung')->maxLength(10),
            TextInput::make('position')->label('Posisi')->maxLength(50),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ];
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('tournament.roster.manage'));
    }
}
