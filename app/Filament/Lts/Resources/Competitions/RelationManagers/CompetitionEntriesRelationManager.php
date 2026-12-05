<?php

namespace App\Filament\Lts\Resources\Competitions\RelationManagers;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionCategoryEntryCapacity;
use App\Services\TenantCompetitionRegistrationService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CompetitionEntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'entries';

    protected static ?string $title = 'SSB Terdaftar';

    public function isReadOnly(): bool
    {
        return ! auth('lts')->user()?->hasPermission('competitions.manage');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        if (! $ownerRecord instanceof Competition) {
            return null;
        }

        return (string) $ownerRecord->entries()
            ->whereNotIn('competition_entries.status', [
                CompetitionEntryStatus::Rejected->value,
                CompetitionEntryStatus::Withdrawn->value,
            ])
            ->distinct()
            ->count('competition_entries.tenant_id');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'tenant',
                'category.ageGroup',
                'tournamentTeam',
            ]))
            ->columns([
                TextColumn::make('tenant.name')->label('SSB')->searchable()->sortable()->weight('bold'),
                TextColumn::make('category.ageGroup.name')->label('Kategori')->searchable()->sortable(),
                TextColumn::make('tournamentTeam.name')->label('Tim SSB')->searchable()->wrap(),
                TextColumn::make('status')
                    ->label('Status pendaftaran')
                    ->badge()
                    ->formatStateUsing(fn (CompetitionEntryStatus $state): string => $state->getLabel())
                    ->color(fn (CompetitionEntryStatus $state): string => $state->getColor()),
                TextColumn::make('submitted_at')->label('Diajukan')->dateTime('d M Y, H:i')->placeholder('—')->sortable(),
            ])
            ->headerActions([
                Action::make('assignSsb')
                    ->label('Assign SSB')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->schema($this->assignmentSchema())
                    ->modalHeading('Assign SSB ke kompetisi')
                    ->modalDescription('Pilih kategori dan tim SSB. Pendaftaran akan masuk ke alur peninjauan yang berlaku.')
                    ->modalWidth('2xl')
                    ->modalSubmitActionLabel('Assign SSB')
                    ->visible(fn (): bool => ! $this->isReadOnly()
                        && $this->getOwnerRecord() instanceof Competition
                        && $this->getOwnerRecord()->status === CompetitionStatus::Registration
                        && $this->hasAvailableCategory())
                    ->action(function (array $data, TenantCompetitionRegistrationService $registration): void {
                        $competition = $this->getOwnerRecord();
                        abort_unless($competition instanceof Competition, 404);

                        $tenant = Tenant::query()
                            ->where('status', 'active')
                            ->findOrFail($data['tenant_id']);

                        $registration->register($tenant, [
                            'competition_id' => (string) $competition->getKey(),
                            'competition_category_id' => (string) $data['competition_category_id'],
                            'tournament_team_id' => (string) $data['tournament_team_id'],
                        ]);

                        Notification::make()
                            ->success()
                            ->title('SSB berhasil didaftarkan ke kategori')
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('viewEntry')
                    ->label('Detail')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (CompetitionEntry $record): string => CompetitionEntryResource::getUrl('edit', ['record' => $record], panel: 'lts'))
                    ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canView($record)),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada SSB terdaftar')
            ->emptyStateDescription('Assign SSB ke kategori kompetisi untuk mulai mengisi daftar peserta.');
    }

    /** @return list<Select> */
    private function assignmentSchema(): array
    {
        return [
            Select::make('competition_category_id')
                ->label('Kategori usia')
                ->options(fn (): array => $this->availableCategoryOptions())
                ->required()
                ->live()
                ->afterStateUpdated(function (Set $set): void {
                    $set('tenant_id', null);
                    $set('tournament_team_id', null);
                })
                ->helperText('Maksimal 8 SSB pada setiap kategori.'),
            Select::make('tenant_id')
                ->label('SSB')
                ->searchable()
                ->required()
                ->live()
                ->disabled(fn (Get $get): bool => blank($get('competition_category_id')))
                ->getSearchResultsUsing(fn (Get $get, string $search): array => $this->tenantOptions($get, $search))
                ->getOptionLabelUsing(fn (?string $value): ?string => blank($value)
                    ? null
                    : Tenant::query()->where('status', 'active')->whereKey($value)->value('name'))
                ->afterStateUpdated(fn (Set $set): mixed => $set('tournament_team_id', null)),
            Select::make('tournament_team_id')
                ->label('Tim / kelompok usia SSB')
                ->searchable()
                ->required()
                ->disabled(fn (Get $get): bool => blank($get('competition_category_id')) || blank($get('tenant_id')))
                ->getSearchResultsUsing(fn (Get $get, string $search): array => $this->teamOptions($get, $search))
                ->getOptionLabelUsing(fn (?string $value, Get $get): ?string => $this->teamLabel($value, $get))
                ->helperText('Tim harus sesuai usia kategori dan memiliki roster yang memenuhi syarat.'),
        ];
    }

    /** @return array<string, string> */
    private function availableCategoryOptions(): array
    {
        $competition = $this->getOwnerRecord();
        if (! $competition instanceof Competition || $competition->status !== CompetitionStatus::Registration) {
            return [];
        }

        $capacity = app(CompetitionCategoryEntryCapacity::class);

        return CompetitionCategory::query()
            ->with('ageGroup')
            ->where('competition_id', $competition->getKey())
            ->where('is_active', true)
            ->whereHas('ageGroup', fn (Builder $query): Builder => $query->where('is_active', true))
            ->whereDoesntHave('bracket')
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (CompetitionCategory $category): bool => $capacity->hasAvailableSlots($category))
            ->mapWithKeys(function (CompetitionCategory $category) use ($capacity): array {
                $limit = $capacity->limitFor($category);
                $quota = $limit === null ? ' tim' : '/' . $limit;

                return [
                    $category->getKey() => $category->ageGroup->name . ' ('
                        . $capacity->registeredSsbCount($category)
                        . $quota . ')',
                ];
            })
            ->all();
    }

    /** @return array<string, string> */
    private function tenantOptions(Get $get, string $search): array
    {
        $category = $this->selectedCategory($get);
        if ($category === null || ! app(CompetitionCategoryEntryCapacity::class)->hasAvailableSlots($category)) {
            return [];
        }

        return Tenant::query()
            ->where('status', 'active')
            ->where('name', 'like', '%' . addcslashes($search, '%_') . '%')
            ->whereHas('tournamentTeams', fn (Builder $query): Builder => $query
                ->whereHas('squad.ageClass', fn (Builder $query): Builder => $query->where('age', $category->ageGroup->age)))
            ->whereDoesntHave('tournamentTeams.competitionEntries', fn (Builder $query): Builder => $query
                ->where('competition_category_id', $category->getKey())
                ->whereNotIn('status', [CompetitionEntryStatus::Rejected->value, CompetitionEntryStatus::Withdrawn->value]))
            ->orderBy('name')
            ->limit(50)
            ->pluck('name', 'id')
            ->all();
    }

    /** @return array<string, string> */
    private function teamOptions(Get $get, string $search): array
    {
        $category = $this->selectedCategory($get);
        $tenantId = $get('tenant_id');
        if ($category === null || blank($tenantId)) {
            return [];
        }

        return TournamentTeam::query()
            ->with(['tenant', 'squad'])
            ->where('tenant_id', $tenantId)
            ->where('name', 'like', '%' . addcslashes($search, '%_') . '%')
            ->whereHas('squad.ageClass', fn (Builder $query): Builder => $query->where('age', $category->ageGroup->age))
            ->whereDoesntHave('competitionEntries', fn (Builder $query): Builder => $query
                ->where('competition_category_id', $category->getKey())
                ->whereNotIn('status', [CompetitionEntryStatus::Rejected->value, CompetitionEntryStatus::Withdrawn->value]))
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (TournamentTeam $team): array => [$team->getKey() => $this->formatTeamLabel($team)])
            ->all();
    }

    private function teamLabel(?string $teamId, Get $get): ?string
    {
        if (blank($teamId) || blank($get('tenant_id'))) {
            return null;
        }

        $team = TournamentTeam::query()
            ->with(['tenant', 'squad'])
            ->where('tenant_id', $get('tenant_id'))
            ->find($teamId);

        return $team ? $this->formatTeamLabel($team) : null;
    }

    private function formatTeamLabel(TournamentTeam $team): string
    {
        return $team->name . ' · ' . ($team->tenant?->name ?? 'SSB') . ' · ' . ($team->squad?->name ?? 'Kelompok usia belum diatur');
    }

    private function selectedCategory(Get $get): ?CompetitionCategory
    {
        $competition = $this->getOwnerRecord();
        if (! $competition instanceof Competition || blank($categoryId = $get('competition_category_id'))) {
            return null;
        }

        return CompetitionCategory::query()
            ->with('ageGroup')
            ->where('competition_id', $competition->getKey())
            ->where('is_active', true)
            ->whereHas('ageGroup', fn (Builder $query): Builder => $query->where('is_active', true))
            ->whereDoesntHave('bracket')
            ->find($categoryId);
    }

    private function hasAvailableCategory(): bool
    {
        return $this->availableCategoryOptions() !== [];
    }
}
