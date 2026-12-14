<?php

namespace App\Filament\App\Resources\Squads\RelationManagers;

use App\Exceptions\ApiException;
use App\Filament\Concerns\RequiresSubscriptionFeature;
use App\Models\CoachProfile;
use App\Models\CoachSquadAssignment;
use App\Models\Squad;
use App\Models\User;
use App\Services\SquadMembershipService;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CoachAssignmentsRelationManager extends RelationManager
{
    use RequiresSubscriptionFeature;

    protected static string $relationship = 'coachAssignments';

    protected static ?string $title = 'Pelatih Aktif';

    protected static bool $showHistory = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return static::includedInPlan()
            && $ownerRecord instanceof Squad
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('squad.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        $squadId = (string) $this->getOwnerRecord()->getKey();

        return $table
            ->columns([
                TextColumn::make('coachProfile.employee.full_name')->label('Pelatih')->searchable(),
                TextColumn::make('starts_at')->label('Mulai')->date(),
                TextColumn::make('ends_at')->label('Selesai')->date(),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['coachProfile:id,employee_id', 'coachProfile.employee:id,full_name'])
                ->where('is_active', ! static::$showHistory)
                ->orderByDesc('starts_at')
                ->orderByDesc('id'))
            ->headerActions([
                Action::make('assignCoach')
                    ->label('Tambah Pelatih')
                    ->modalWidth('4xl')
                    ->extraModalWindowAttributes([
                        'class' => 'ssb-add-coach-modal',
                    ])
                    ->schema($this->formComponents(true))
                    ->visible(function (): bool {
                        $squad = $this->getOwnerRecord();

                        return ! static::$showHistory
                            && static::canAssign()
                            && $squad instanceof Squad
                            && ! $squad->coachAssignments()->active()->exists();
                    })
                    ->action(function (array $data) use ($squadId): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        try {
                            app(SquadMembershipService::class)->assignCoach($user, [
                                ...$data,
                                'squad_id' => $squadId,
                                'assignment_type' => CoachSquadAssignment::TYPE_HEAD,
                            ]);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal menambahkan pelatih')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Pelatih berhasil ditambahkan')
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('replaceCoach')
                    ->label('Ubah Pelatih')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Ubah pelatih')
                    ->schema($this->formComponents())
                    ->requiresConfirmation()
                    ->fillForm(fn (CoachSquadAssignment $record): array => $record->only(['coach_profile_id', 'starts_at']))
                    ->visible(fn (CoachSquadAssignment $record): bool => static::canAssign() && $record->is_active)
                    ->action(function (CoachSquadAssignment $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        try {
                            app(SquadMembershipService::class)->replaceCoach($user, $record, $data);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal mengganti pelatih')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Pelatih tim berhasil diubah')
                            ->send();
                    }),
                Action::make('endAssignment')
                    ->label('Akhiri')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Akhiri penugasan')
                    ->requiresConfirmation()
                    ->visible(fn (CoachSquadAssignment $record): bool => static::canEnd() && $record->is_active)
                    ->action(function (CoachSquadAssignment $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        try {
                            app(SquadMembershipService::class)->endCoachAssignment($user, (string) $record->id);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal mengakhiri penugasan')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Penugasan pelatih berhasil diakhiri')
                            ->send();
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(bool $onlyUnassigned = false): array
    {
        return [
            Select::make('coach_profile_id')
                ->label('Pelatih')
                ->options(function () use ($onlyUnassigned): array {
                    $query = CoachProfile::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->with('employee');

                    if ($onlyUnassigned) {
                        $query->whereDoesntHave('squadAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active());
                    }

                    return $query
                        ->get()
                        ->mapWithKeys(fn (CoachProfile $coach): array => [$coach->id => $coach->employee?->full_name ?? (string) $coach->id])
                        ->all();
                })
                ->helperText(fn (): ?string => $onlyUnassigned && $this->availableCoachOptions() === []
                    ? 'Semua pelatih sudah memiliki tim.'
                    : null)
                ->searchable()
                ->preload()
                ->required()
                ->validationMessages([
                    'required' => 'Pelatih wajib dipilih.',
                ]),
            DatePicker::make('starts_at')
                ->label('Mulai')
                ->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())
                ->required()
                ->validationMessages([
                    'required' => 'Tanggal mulai wajib diisi.',
                ]),
        ];
    }

    /** @return array<string, string> */
    private function availableCoachOptions(): array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        return CoachProfile::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereDoesntHave('squadAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active())
            ->pluck('id', 'id')
            ->mapWithKeys(fn (mixed $id): array => [(string) $id => (string) $id])
            ->all();
    }

    private static function canAssign(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('squad.coach.assign'));
    }

    private static function canEnd(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('squad.coach.end_assignment'));
    }
}
