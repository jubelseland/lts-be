<?php

namespace App\Filament\Lts\Resources\Competitions\RelationManagers;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Tables\CompetitionEntriesTable;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionCategoryEntryCapacity;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\TenantCompetitionRegistrationService;
use App\Support\NotificationBody;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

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
            ->where('competition_entries.status', CompetitionEntryStatus::Approved->value)
            ->distinct()
            ->count('competition_entries.tenant_id');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->where('competition_entries.status', CompetitionEntryStatus::Approved->value)
                ->with([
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
                    ->modalDescription('Pilih kategori, lalu pilih satu atau beberapa tim SSB yang memenuhi syarat. Tab ini hanya menampilkan SSB yang sudah diterima; pendaftaran yang belum diterima ada di menu Pendaftaran & Tagihan.')
                    ->modalWidth('3xl')
                    ->modalSubmitActionLabel('Assign SSB terpilih')
                    ->visible(fn (): bool => ! $this->isReadOnly() && $this->hasFreeCategory())
                    ->disabled(fn (): bool => $this->assignUnavailableReason() !== null)
                    ->tooltip(fn (): ?string => $this->assignUnavailableReason())
                    ->action(function (Action $action, array $data, TenantCompetitionRegistrationService $registration, CompetitionEntryLifecycleService $lifecycle): void {
                        $competition = $this->getOwnerRecord();
                        abort_unless($competition instanceof Competition, 404);

                        $this->assertSelectionFitsQuota($action, $competition, $data);

                        $teams = TournamentTeam::query()
                            ->with('tenant')
                            ->whereIn('id', $data['tournament_team_ids'])
                            ->get()
                            ->sortBy(fn (TournamentTeam $team): int => (int) array_search($team->getKey(), array_values($data['tournament_team_ids']), true));

                        $registered = 0;
                        $failures = [];
                        $actor = auth('lts')->user();
                        $approve = (bool) ($data['auto_approve'] ?? false) && $this->canApproveOnAssign();

                        foreach ($teams as $team) {
                            try {
                                $entry = $registration->register($team->tenant, [
                                    'competition_id' => (string) $competition->getKey(),
                                    'competition_category_id' => (string) $data['competition_category_id'],
                                    'tournament_team_id' => (string) $team->getKey(),
                                ]);
                                $registered++;
                            } catch (ValidationException $exception) {
                                $failures[] = ($team->tenant?->name ?? 'SSB') . ' · ' . $team->name . ': ' . collect($exception->errors())->flatten()->first();

                                continue;
                            }

                            if (! $approve || ! $actor instanceof LtsUser) {
                                continue;
                            }

                            try {
                                $lifecycle->approve($entry->refresh(), $actor);
                            } catch (ValidationException $exception) {
                                $failures[] = ($team->tenant?->name ?? 'SSB') . ' · ' . $team->name . ' (terdaftar, tetapi gagal diterima): ' . collect($exception->errors())->flatten()->first();
                            }
                        }

                        $notification = Notification::make();

                        if ($registered > 0 && $failures === []) {
                            $notification->success()->title($registered . ' SSB berhasil didaftarkan ke kategori');
                        } elseif ($registered > 0) {
                            $notification->warning()
                                ->title($registered . ' SSB berhasil didaftarkan, ' . count($failures) . ' gagal')
                                ->body(NotificationBody::fromText(implode("\n", $failures)));
                        } else {
                            $notification->danger()->title('Tidak ada SSB yang berhasil didaftarkan')->body(NotificationBody::fromText(implode("\n", $failures)));
                        }

                        $notification->persistent($failures !== [])->send();
                    }),
            ])
            ->recordActions([
                CompetitionEntriesTable::reviewAction(iconOnly: false, allowWithdrawal: false),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada SSB terdaftar')
            ->emptyStateDescription('SSB muncul di sini setelah pendaftarannya diterima.');
    }

    private function canApproveOnAssign(): bool
    {
        $user = auth('lts')->user();

        return $user instanceof LtsUser && $user->is_active && $user->hasPermission('entries.manage');
    }

    /** @return list<Select|Toggle> */
    private function assignmentSchema(): array
    {
        return [
            Select::make('competition_category_id')
                ->label('Kategori usia')
                ->options(fn (): array => $this->availableCategoryOptions())
                ->searchable()
                ->optionsLimit(100)
                ->native(false)
                ->required()
                ->live()
                ->afterStateUpdated(function (Set $set): void {
                    $set('tournament_team_ids', []);
                    $set('select_all', false);
                })
                ->helperText(fn (Get $get): string => $this->categoryQuotaText($get)),
            Toggle::make('select_all')
                ->label('Pilih semua tim yang memenuhi syarat')
                ->helperText('Memilih satu tim dari setiap SSB sampai kuota kategori terisi.')
                ->live()
                ->dehydrated(false)
                ->visible(fn (Get $get): bool => filled($get('competition_category_id')))
                ->afterStateUpdated(function (Set $set, Get $get, bool $state): void {
                    $set('tournament_team_ids', $state ? $this->defaultTeamSelection($get) : []);
                }),
            Select::make('tournament_team_ids')
                ->label('Tim SSB')
                ->options(fn (Get $get): array => $this->teamOptions($get))
                ->multiple()
                ->placeholder(fn (Get $get): string => blank($get('competition_category_id'))
                    ? 'Pilih kategori usia terlebih dahulu'
                    : 'Pilih satu atau beberapa tim SSB')
                ->searchable()
                ->searchPrompt('Ketik nama SSB atau tim...')
                ->noOptionsMessage('Tidak ada tim SSB yang memenuhi syarat untuk kategori ini')
                ->noSearchResultsMessage('Tim SSB tidak ditemukan')
                ->optionsLimit(1000)
                ->native(false)
                ->required()
                ->minItems(1)
                ->maxItems(fn (Get $get): ?int => $this->remainingSlots($get))
                ->validationMessages([
                    'max' => 'Jumlah tim yang dipilih melebihi sisa kuota kategori ini.',
                ])
                ->disabled(fn (Get $get): bool => blank($get('competition_category_id')))
                ->rules([
                    fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        $tenantIds = TournamentTeam::query()->whereIn('id', (array) $value)->pluck('tenant_id');

                        if ($tenantIds->count() !== $tenantIds->unique()->count()) {
                            $fail('Satu SSB hanya dapat mendaftarkan satu tim pada setiap kategori. Pilih satu tim per SSB.');
                        }
                    },
                ])
                ->helperText(fn (Get $get): string => $this->teamHelperText($get)),
            Toggle::make('auto_approve')
                ->label('Langsung terima pendaftaran')
                ->helperText('Pendaftaran langsung berstatus Terdaftar. Kalau dimatikan, tetap Diajukan dan diterima lewat menu Pendaftaran & Tagihan.')
                ->default(true)
                ->visible(fn (): bool => $this->canApproveOnAssign()),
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
            ->where(fn (Builder $query): Builder => $query->whereNull('registration_fee')->orWhere('registration_fee', '<', 1))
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

    private function categoryQuotaText(Get $get): string
    {
        $category = $this->selectedCategory($get);

        if ($category === null) {
            return 'Batas SSB mengikuti pengaturan kategori kompetisi.';
        }

        $capacity = app(CompetitionCategoryEntryCapacity::class);
        $limit = $capacity->limitFor($category);
        $registered = $capacity->registeredSsbCount($category);

        return $limit === null
            ? "Kategori ini tidak dibatasi jumlah SSB (terdaftar {$registered} SSB)."
            : "Batas kategori {$limit} SSB: terdaftar {$registered}, sisa " . max($limit - $registered, 0) . '.';
    }

    /**
     * Re-checks the quota against the database at submit time so a stale form can never register more teams than the category allows.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertSelectionFitsQuota(Action $action, Competition $competition, array $data): void
    {
        $category = CompetitionCategory::query()
            ->where('competition_id', $competition->getKey())
            ->find($data['competition_category_id']);

        if (! $category instanceof CompetitionCategory) {
            return;
        }

        if (($category->registration_fee ?? 0) > 0) {
            Notification::make()
                ->danger()
                ->title('Kategori berbayar tidak dapat di-assign')
                ->body('Assign SSB hanya untuk kategori gratis. Kategori berbayar didaftarkan SSB sendiri dari dashboard SSB.')
                ->persistent()
                ->send();

            $action->cancel();
        }

        $capacity = app(CompetitionCategoryEntryCapacity::class);
        $limit = $capacity->limitFor($category);

        if ($limit === null) {
            return;
        }

        $selected = TournamentTeam::query()->whereIn('id', (array) $data['tournament_team_ids'])->pluck('tenant_id')->unique()->count();
        $remaining = max($limit - $capacity->registeredSsbCount($category), 0);

        if ($selected <= $remaining) {
            return;
        }

        Notification::make()
            ->danger()
            ->title('Melebihi kuota kategori')
            ->body("Anda memilih {$selected} SSB, sedangkan sisa kuota kategori ini {$remaining} dari batas {$limit}. Tidak ada SSB yang didaftarkan.")
            ->persistent()
            ->send();

        $action->cancel();
    }

    private function remainingSlots(Get $get): ?int
    {
        $category = $this->selectedCategory($get);
        if ($category === null) {
            return null;
        }

        $capacity = app(CompetitionCategoryEntryCapacity::class);
        $limit = $capacity->limitFor($category);

        return $limit === null ? null : max($limit - $capacity->registeredSsbCount($category), 0);
    }

    private function teamHelperText(Get $get): string
    {
        if ($this->selectedCategory($get) === null) {
            return 'Pilih kategori terlebih dahulu.';
        }

        $remaining = $this->remainingSlots($get);
        $quota = $remaining === null ? 'Kuota tidak dibatasi.' : "Sisa kuota {$remaining} SSB.";

        return "Hanya tim yang usianya sesuai kategori, berada di zona kompetisi, dan sudah memiliki roster. Satu tim per SSB. {$quota}";
    }

    /** @return list<string> */
    private function defaultTeamSelection(Get $get): array
    {
        $remaining = $this->remainingSlots($get);

        return $this->eligibleTeams($get)
            ->unique('tenant_id')
            ->when($remaining !== null, fn (Collection $teams): Collection => $teams->take($remaining))
            ->pluck('id')
            ->map(fn (mixed $id): string => (string) $id)
            ->values()
            ->all();
    }

    /** @return array<string, array<string, string>> */
    private function teamOptions(Get $get): array
    {
        return $this->eligibleTeams($get)
            ->groupBy(fn (TournamentTeam $team): string => $team->tenant?->name ?? 'SSB')
            ->map(fn (Collection $teams): array => $teams
                ->mapWithKeys(fn (TournamentTeam $team): array => [$team->getKey() => $this->formatTeamLabel($team)])
                ->all())
            ->sortKeys()
            ->all();
    }

    /** @return Collection<int, TournamentTeam> */
    private function eligibleTeams(Get $get): Collection
    {
        $category = $this->selectedCategory($get);
        $competition = $this->getOwnerRecord();
        if ($category === null || ! $competition instanceof Competition || ! app(CompetitionCategoryEntryCapacity::class)->hasAvailableSlots($category)) {
            return new Collection;
        }

        $registeredTenantIds = CompetitionEntry::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNotIn('status', [CompetitionEntryStatus::Rejected->value, CompetitionEntryStatus::Withdrawn->value])
            ->pluck('tenant_id');

        return TournamentTeam::query()
            ->with(['tenant', 'ageClass', 'squad.ageClass'])
            ->withCount('rosters')
            ->whereHas('tenant', fn (Builder $query): Builder => $query->where('status', 'active'))
            ->whereNotIn('tenant_id', $registeredTenantIds)
            ->has('rosters')
            ->where(function (Builder $query) use ($category): void {
                $query
                    ->whereHas('ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('age', $category->ageGroup->age))
                    ->orWhereHas('squad.ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('age', $category->ageGroup->age));
            })
            ->orderBy('name')
            ->get()
            ->filter(fn (TournamentTeam $team): bool => $team->tenant instanceof Tenant
                && $team->tenant->isEligibleForCompetition($competition)
                && ($category->max_roster_size === null || $team->rosters_count <= $category->max_roster_size))
            ->values();
    }

    private function formatTeamLabel(TournamentTeam $team): string
    {
        return $team->name . ' · ' . ($team->resolvedAgeClass()?->name ?? $team->squad?->name ?? 'Kelompok usia belum diatur') . ' · ' . $team->rosters_count . ' siswa';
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
            ->where(fn (Builder $query): Builder => $query->whereNull('registration_fee')->orWhere('registration_fee', '<', 1))
            ->whereHas('ageGroup', fn (Builder $query): Builder => $query->where('is_active', true))
            ->whereDoesntHave('bracket')
            ->find($categoryId);
    }

    private function hasFreeCategory(): bool
    {
        $competition = $this->getOwnerRecord();

        return $competition instanceof Competition
            && $competition->categories()
                ->where('is_active', true)
                ->where(fn (Builder $query): Builder => $query->whereNull('registration_fee')->orWhere('registration_fee', '<', 1))
                ->exists();
    }

    private function assignUnavailableReason(): ?string
    {
        $competition = $this->getOwnerRecord();

        if (! $competition instanceof Competition) {
            return null;
        }

        if ($competition->status !== CompetitionStatus::Registration) {
            return 'Ubah status kompetisi ke "Pendaftaran" terlebih dahulu (status saat ini: ' . $competition->status->getLabel() . ').';
        }

        return $this->availableCategoryOptions() === []
            ? 'Tidak ada kategori gratis yang menerima pendaftaran: kuota sudah penuh atau bagan sudah dibuat.'
            : null;
    }
}
