<?php

namespace App\Filament\Lts\Resources\Competitions\RelationManagers;

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Enums\StandingsTieBreaker;
use App\Filament\Lts\Pages\CompetitionBracket as CompetitionBracketPage;
use App\Jobs\AnnounceOpenCompetitionRegistration;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionTemplate;
use App\Support\CompetitionCategoryStepGuide;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoriesRelationManager extends RelationManager
{
    private const QUALIFIER_SEEDING_NOTE = 'Tim dengan peringkat teratas jadi unggulan: dipasangkan dengan lawan paling lemah dan, bila jumlah tim lolos bukan 4, 8, atau 16, lolos langsung ke babak berikutnya.';

    protected static string $relationship = 'categories';

    public function isReadOnly(): bool
    {
        return ! auth('lts')->user()?->hasPermission('competitions.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('competition_age_group_ids')
                ->label('Kelompok usia')
                ->multiple()
                ->options(function (): array {
                    $owner = $this->getOwnerRecord();
                    $existingAgeGroupIds = $owner instanceof Competition
                        ? $owner->categories()->pluck('competition_age_group_id')->filter()->all()
                        : [];

                    return CompetitionAgeGroup::query()
                        ->where('is_active', true)
                        ->when($existingAgeGroupIds !== [], fn (Builder $query): Builder => $query->whereNotIn('id', $existingAgeGroupIds))
                        ->orderBy('age')
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all();
                })
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    if (! is_array($state) || $state === []) {
                        $set('code', null);

                        return;
                    }

                    $codes = CompetitionAgeGroup::query()
                        ->whereKey($state)
                        ->orderBy('age')
                        ->orderBy('name')
                        ->pluck('age')
                        ->map(fn (int $age): string => 'U' . $age)
                        ->all();

                    $set('code', $codes === [] ? null : implode(', ', $codes));
                })
                ->rule(function (): Closure {
                    return function (string $attribute, mixed $value, Closure $fail): void {
                        if (! is_array($value) || $value === []) {
                            return;
                        }

                        $owner = $this->getOwnerRecord();

                        if (! $owner instanceof Competition) {
                            return;
                        }

                        $existingNames = CompetitionCategory::query()
                            ->where('competition_id', $owner->getKey())
                            ->whereIn('competition_age_group_id', $value)
                            ->pluck('name')
                            ->all();

                        if ($existingNames !== []) {
                            $fail('Kelompok usia sudah terdaftar pada kompetisi ini: ' . implode(', ', $existingNames) . '.');
                        }
                    };
                })
                ->visible(fn (?CompetitionCategory $record): bool => $record === null)
                ->required(fn (?CompetitionCategory $record): bool => $record === null)
                ->helperText('Bisa pilih lebih dari satu kelompok usia sekaligus untuk menerapkan aturan kategori yang sama.'),
            Select::make('competition_age_group_id')
                ->label('Kelompok usia')
                ->relationship(
                    'ageGroup',
                    'name',
                    modifyQueryUsing: fn (Builder $query, ?CompetitionCategory $record): Builder => $query
                        ->where(function (Builder $ageGroupQuery) use ($record): void {
                            $ageGroupQuery->where('is_active', true);

                            if ($record !== null && filled($record->competition_age_group_id)) {
                                $ageGroupQuery->orWhereKey($record->competition_age_group_id);
                            }
                        })
                        ->orderBy('age')
                        ->orderBy('name'),
                )
                ->searchable()
                ->live()
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    $age = filled($state) ? CompetitionAgeGroup::query()->whereKey($state)->value('age') : null;
                    $set('code', $age ? 'U' . $age : null);
                })
                ->preload()
                ->scopedUnique(
                    CompetitionCategory::class,
                    'competition_age_group_id',
                    ignoreRecord: true,
                    modifyQueryUsing: fn (Builder $query): Builder => $query->where('competition_id', $this->getOwnerRecord()->getKey()),
                )
                ->visible(fn (?CompetitionCategory $record): bool => $record !== null)
                ->required(fn (?CompetitionCategory $record): bool => $record !== null),
            TextInput::make('code')->label('Kode otomatis')->readOnly()
                ->maxLength(fn (?CompetitionCategory $record): ?int => $record === null ? null : 40)
                ->dehydrated(fn (?CompetitionCategory $record): bool => $record !== null)
                ->helperText('Dibuat otomatis dari usia kelompok, contoh: U14.'),
            TextInput::make('sort_order')->label('Urutan')->numeric()->integer()->minValue(0)->default(0)->required(),
            Toggle::make('is_active')->label('Kelompok usia aktif')->default(true),
            TextInput::make('registration_fee')->label('Biaya pendaftaran')->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
                ->stripCharacters('.')->numeric()->integer()->minValue(0)
                ->prefix('Rp')->helperText('Kosongkan atau isi 0 untuk kategori tanpa biaya. Biaya hanya dapat diubah selama Draf atau Pendaftaran.')
                ->disabled(fn (): bool => ! ($this->getOwnerRecord() instanceof Competition
                    && in_array($this->getOwnerRecord()->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true))),
            Section::make('Format pertandingan')
                ->schema($this->formatFields())
                ->visible(fn (): bool => $this->isCupOrLeagueCompetition())
                ->columnSpanFull(),
            Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(2000)->columnSpanFull(),
            Section::make('Aturan Roster / Kelayakan')->schema(function (): array {
                $presetSizes = [12, 14, 15, 16, 18, 20, 22, 23, 25, 30];

                return [
                    Select::make('max_roster_size_preset')
                        ->label('Maksimal pemain per tim')
                        ->options(self::buildPresetOptions($presetSizes, 'pemain', includeUnlimitedAndCustom: true))
                        ->default('unlimited')
                        ->selectablePlaceholder(false)
                        ->live()
                        ->dehydrated(false)
                        ->afterStateHydrated(function (Select $component, ?CompetitionCategory $record) use ($presetSizes): void {
                            $component->state(self::resolvePresetState(
                                $record?->max_roster_size,
                                $presetSizes,
                                allowUnlimitedAndCustom: true,
                            ));
                        })
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            if ($state === null || $state === '' || $state === 'unlimited') {
                                $set('max_roster_size', null);

                                return;
                            }

                            if ($state !== 'custom' && ctype_digit($state)) {
                                $set('max_roster_size', (int) $state);
                            }
                        })
                        ->helperText('Jumlah maksimal pemain yang dapat didaftarkan dalam roster satu tim untuk kelompok usia ini. Pilih angka umum, atau pilih Input manual (kosongkan atau isi 0 untuk unlimited).'),
                    TextInput::make('max_roster_size')
                        ->label('Jumlah maksimal pemain (input manual)')
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->placeholder('Kosongkan atau isi 0 untuk unlimited')
                        ->helperText('Kosongkan atau isi 0 jika jumlah pemain per tim tidak dibatasi (unlimited).')
                        ->visible(fn (Get $get): bool => $get('max_roster_size_preset') === 'custom')
                        ->dehydratedWhenHidden()
                        ->dehydrateStateUsing(fn (mixed $state, Get $get): ?int => self::resolveDehydratedLimit($get('max_roster_size_preset'), $state)),
                ];
            })->columns(1)->columnSpanFull(),
            Section::make('Pengaturan lanjutan: poin & pemecah seri')->schema([
                TextInput::make('points_for_win')->label('Poin menang')->numeric()->integer()->minValue(0)->default(3)->required(),
                TextInput::make('points_for_draw')->label('Poin seri')->numeric()->integer()->minValue(0)->default(1)->required(),
                TextInput::make('points_for_loss')->label('Poin kalah')->numeric()->integer()->minValue(0)->default(0)->required(),
                Select::make('standings_tie_breakers')->label('Urutan pemecah seri')
                    ->options(StandingsTieBreaker::options())
                    ->multiple()->reorderable()->default(array_map(
                        fn (StandingsTieBreaker $criterion): string => $criterion->value,
                        StandingsTieBreaker::defaults(),
                    ))
                    ->helperText('Kriteria umum sepak bola. Urutan ini diterapkan satu per satu saat poin sama dan dapat disesuaikan dengan peraturan kompetisi.')
                    ->columnSpanFull(),
            ])->columns(3)->columnSpanFull()
                ->collapsible()
                ->collapsed()
                ->visible(fn (Get $get): bool => ! $this->isCupCompetition() || $this->isGroupCupFlow($get))
                ->disabled(fn (): bool => ! ($this->getOwnerRecord() instanceof Competition
                    && in_array($this->getOwnerRecord()->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true))),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('ageGroup.name')->label('Kelompok usia')->searchable()->sortable(),
            TextColumn::make('code')->label('Kode')->placeholder('—'),
            TextColumn::make('competitionTemplate.format')->label('Pertandingan')->placeholder('—')
                ->formatStateUsing(function (?CompetitionTemplateFormat $state, CompetitionCategory $record): string {
                    if ($record->format()?->hasTwoPhases()) {
                        return $record->format()->getLabel();
                    }

                    return $state === null
                        ? '—'
                        : ($this->matchFormatOptions()[$state->value] ?? $state->getLabel());
                }),
            TextColumn::make('team_limit')->label('Batas tim')->formatStateUsing(
                fn (?int $state): string => $state === null
                    ? ($this->isLeagueCompetition() ? 'Unlimited' : '—')
                    : $state . ' tim',
            ),
            TextColumn::make('next_step')->label('Langkah berikutnya')
                ->state(fn (CompetitionCategory $record): string => app(CompetitionCategoryStepGuide::class)->current($record)?->label ?? 'Selesai 🏆')
                ->badge()
                ->color(fn (string $state): string => $state === 'Selesai 🏆' ? 'success' : 'primary')
                ->visible(fn (): bool => $this->isCupOrLeagueCompetition()),
            TextColumn::make('sort_order')->label('Urutan')->sortable(),
            TextColumn::make('is_active')->label('Status')->badge()
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
        ])->headerActions([
            CreateAction::make()
                ->mutateDataUsing(fn (array $data): array => $this->resolveFlow($this->resolveMatchFormat($data)))
                ->using(function (array $data, CreateAction $action): CompetitionCategory {
                    $owner = $this->getOwnerRecord();

                    if (! $owner instanceof Competition) {
                        throw ValidationException::withMessages([
                            'competition_age_group_ids' => 'Kompetisi tidak ditemukan.',
                        ]);
                    }

                    $rawIds = $data['competition_age_group_ids']
                        ?? (isset($data['competition_age_group_id']) ? [$data['competition_age_group_id']] : []);
                    $ageGroupIds = array_values(array_unique(array_filter(array_map(
                        static fn (mixed $id): string => is_scalar($id) ? (string) $id : '',
                        is_array($rawIds) ? $rawIds : [],
                    ))));

                    if ($ageGroupIds === []) {
                        throw ValidationException::withMessages([
                            'competition_age_group_ids' => 'Pilih minimal satu kelompok usia.',
                        ]);
                    }

                    $sharedAttributes = Arr::except($data, ['competition_age_group_ids', 'competition_age_group_id', 'code']);
                    $baseSortOrder = isset($sharedAttributes['sort_order']) ? (int) $sharedAttributes['sort_order'] : 0;

                    $orderedAgeGroups = CompetitionAgeGroup::query()
                        ->where('is_active', true)
                        ->whereKey($ageGroupIds)
                        ->orderBy('age')
                        ->orderBy('name')
                        ->get();

                    if ($orderedAgeGroups->count() !== count($ageGroupIds)) {
                        throw ValidationException::withMessages([
                            'competition_age_group_ids' => 'Sebagian kelompok usia yang dipilih tidak ditemukan atau sedang nonaktif.',
                        ]);
                    }

                    $firstCategory = DB::transaction(function () use ($owner, $orderedAgeGroups, $sharedAttributes, $baseSortOrder): CompetitionCategory {
                        /** @var CompetitionCategory|null $first */
                        $first = null;
                        $categoryIds = [];

                        foreach ($orderedAgeGroups as $index => $ageGroup) {
                            $alreadyExists = CompetitionCategory::query()
                                ->where('competition_id', $owner->getKey())
                                ->where('competition_age_group_id', $ageGroup->getKey())
                                ->exists();

                            if ($alreadyExists) {
                                throw ValidationException::withMessages([
                                    'competition_age_group_ids' => 'Kelompok usia ' . $ageGroup->name . ' sudah terdaftar pada kompetisi ini.',
                                ]);
                            }

                            $category = new CompetitionCategory;
                            $category->fill([
                                ...$sharedAttributes,
                                'competition_id' => $owner->getKey(),
                                'competition_age_group_id' => $ageGroup->getKey(),
                                'sort_order' => $baseSortOrder + $index,
                            ]);
                            $category->save();
                            $categoryIds[] = (string) $category->getKey();

                            $first ??= $category;
                        }

                        if ($first === null) {
                            throw ValidationException::withMessages([
                                'competition_age_group_ids' => 'Pilih minimal satu kelompok usia.',
                            ]);
                        }

                        if ($owner->status === CompetitionStatus::Registration) {
                            AnnounceOpenCompetitionRegistration::dispatch((string) $owner->getKey(), $categoryIds)->afterCommit();
                        }

                        return $first;
                    });

                    $action->successNotificationTitle(
                        $orderedAgeGroups->count() > 1
                            ? $orderedAgeGroups->count() . ' kategori kelompok usia berhasil dibuat'
                            : __('filament-actions::create.single.notifications.created.title'),
                    );

                    return $firstCategory;
                }),
        ])->recordActions([
            Action::make('nextStep')
                ->label('Kerjakan sekarang')
                ->icon('heroicon-o-arrow-right-circle')
                ->color('primary')
                ->url(fn (CompetitionCategory $record): ?string => app(CompetitionCategoryStepGuide::class)->current($record)?->url)
                ->visible(fn (CompetitionCategory $record): bool => $this->isCupOrLeagueCompetition()
                    && app(CompetitionCategoryStepGuide::class)->current($record)?->url !== null),
            Action::make('viewBracket')
                ->label(fn (CompetitionCategory $record): string => $record->bracket()->exists() ? 'Lihat bagan' : 'Buat bagan')
                ->icon('heroicon-o-squares-2x2')
                ->url(fn (CompetitionCategory $record): string => CompetitionBracketPage::getUrl(['category' => $record->getKey()], panel: 'lts'))
                ->visible(fn (CompetitionCategory $record): bool => $this->isCupCompetition()
                    && ($record->format() !== CompetitionCategoryFormat::GroupKnockout || $record->bracket()->exists())),
            EditAction::make()
                ->mutateDataUsing(fn (array $data): array => $this->resolveFlow($this->resolveMatchFormat($data))),
        ])
            ->emptyStateHeading('Belum ada kelompok usia')
            ->emptyStateDescription('Tambahkan kelompok usia untuk kompetisi ini.');
    }

    /**
     * Orders the format questions the way an organiser answers them: how the competition runs, the first phase, who goes through, the knockout, then the team limit.
     *
     * @return list<Component>
     */
    private function formatFields(): array
    {
        if ($this->isCupCompetition()) {
            return [
                $this->cupFlowField(),
                $this->groupMatchFormatField(),
                $this->qualifierCountField(),
                $this->matchFormatField(),
                $this->thirdPlaceMatchField(),
                $this->teamLimitPresetField(),
                $this->teamLimitField(),
            ];
        }

        return [
            $this->leagueFlowField(),
            $this->matchFormatField(),
            $this->qualifierCountField(),
            $this->playoffMatchFormatField(),
            $this->thirdPlaceMatchField(),
            $this->teamLimitPresetField(),
            $this->teamLimitField(),
        ];
    }

    private function cupFlowField(): Radio
    {
        return Radio::make('cup_flow')
            ->label('Bagaimana turnamen berjalan?')
            ->options([
                'knockout' => 'Knockout langsung — Tim diundi ke bagan. Kalah langsung gugur.',
                'group_knockout' => 'Fase grup lalu knockout — Seperti Piala Dunia. Tim bermain di grup, tim teratas lanjut ke bagan.',
            ])
            ->default('knockout')
            ->live()
            ->afterStateHydrated(function (Radio $component, ?CompetitionCategory $record): void {
                $component->state($record?->uses_group_stage ? 'group_knockout' : 'knockout');
            })
            ->afterStateUpdated(function (Set $set): void {
                $set('team_limit_preset', null);
                $set('team_limit', null);
            })
            ->visible(fn (): bool => $this->isCupCompetition())
            ->disabled(fn (?CompetitionCategory $record): bool => $this->isPhaseSetupLocked($record));
    }

    private function groupMatchFormatField(): Radio
    {
        return Radio::make('group_match_format')
            ->label('Berapa kali tim bertemu di grup?')
            ->options([
                CompetitionTemplateFormat::LeagueSingleRound->value => '1× (satu putaran)',
                CompetitionTemplateFormat::LeagueHomeAway->value => '2× (kandang dan tandang)',
            ])
            ->helperText('1× = tiap tim bertemu satu kali dengan tiap tim lain di grupnya. 2× = bertemu dua kali (kandang dan tandang), jadwalnya dua kali lebih banyak.')
            ->default(CompetitionTemplateFormat::LeagueSingleRound->value)
            ->afterStateHydrated(function (Radio $component, ?CompetitionCategory $record): void {
                $format = $record?->uses_group_stage ? $record->phaseTemplate?->format : null;

                if ($format instanceof CompetitionTemplateFormat) {
                    $component->state($format->value);
                }
            })
            ->visible(fn (Get $get): bool => $this->isGroupCupFlow($get))
            ->disabled(fn (?CompetitionCategory $record): bool => $this->isPhaseSetupLocked($record));
    }

    private function leagueFlowField(): Radio
    {
        return Radio::make('league_flow')
            ->label('Bagaimana juara ditentukan?')
            ->options([
                'league' => 'Liga saja — Semua tim saling bertemu. Juara adalah poin tertinggi.',
                'playoff' => 'Liga lalu playoff — Setelah liga selesai, tim teratas lanjut ke bagan untuk menentukan juara.',
            ])
            ->default('league')
            ->live()
            ->afterStateHydrated(function (Radio $component, ?CompetitionCategory $record): void {
                $component->state($record?->knockout_qualifier_count !== null ? 'playoff' : 'league');
            })
            ->visible(fn (): bool => $this->isLeagueCompetition())
            ->disabled(fn (?CompetitionCategory $record): bool => $this->isPhaseSetupLocked($record));
    }

    private function qualifierCountField(): TextInput
    {
        return TextInput::make('knockout_qualifier_count')
            ->label(fn (): string => $this->isCupCompetition() ? 'Jumlah tim lolos ke knockout' : 'Jumlah tim lolos ke playoff')
            ->numeric()
            ->integer()
            ->minValue(2)
            ->helperText(fn (): string => $this->isCupCompetition()
                ? 'Contoh: 3 grup dan 8 tim lolos = 2 teratas tiap grup + 2 peringkat 3 terbaik. Pembagian dihitung otomatis setelah grup dibuat. ' . self::QUALIFIER_SEEDING_NOTE
                : 'Contoh: 4 tim = peringkat 1–4 bertanding di semifinal. ' . self::QUALIFIER_SEEDING_NOTE)
            ->required(fn (Get $get): bool => $get('league_flow') === 'playoff' || $this->isGroupCupFlow($get))
            ->visible(fn (Get $get): bool => ($this->isLeagueCompetition() && $get('league_flow') === 'playoff') || $this->isGroupCupFlow($get))
            ->disabled(fn (?CompetitionCategory $record): bool => $this->isPhaseSetupLocked($record));
    }

    /**
     * How the knockout ties are played in a CUP, or how often teams meet in a league.
     */
    private function matchFormatField(): Radio
    {
        return Radio::make('match_format')
            ->label(fn (): string => $this->isCupCompetition() ? 'Pertandingan knockout' : 'Berapa kali tim saling bertemu?')
            ->options(fn (): array => $this->matchFormatOptions())
            ->helperText(fn (): ?string => $this->isCupCompetition() ? 'Final dan perebutan juara 3 selalu 1 laga. Pilih 2 leg bila tiap pertandingan sebelum final dimainkan kandang dan tandang.' : null)
            ->default(fn (): string => $this->isCupCompetition()
                ? CompetitionTemplateFormat::SingleMatch->value
                : CompetitionTemplateFormat::LeagueSingleRound->value)
            ->afterStateHydrated(function (Radio $component, ?CompetitionCategory $record): void {
                $format = $record?->competitionTemplate?->format;

                if ($format instanceof CompetitionTemplateFormat && array_key_exists($format->value, $this->matchFormatOptions())) {
                    $component->state($format->value);
                }
            })
            ->required(fn (): bool => $this->isCupCompetition())
            ->visible(fn (): bool => $this->isCupOrLeagueCompetition())
            ->disabled(fn (?CompetitionCategory $record): bool => $record?->bracket()->exists() ?? false);
    }

    private function playoffMatchFormatField(): Radio
    {
        return Radio::make('playoff_match_format')
            ->label('Pertandingan playoff')
            ->options([
                CompetitionTemplateFormat::SingleMatch->value => '1 laga — kalah langsung gugur',
                CompetitionTemplateFormat::HomeAway->value => '2 leg kandang-tandang — pemenang dari skor agregat',
            ])
            ->default(CompetitionTemplateFormat::SingleMatch->value)
            ->helperText('Final dan perebutan juara 3 selalu 1 laga.')
            ->afterStateHydrated(function (Radio $component, ?CompetitionCategory $record): void {
                $format = $record?->phaseTemplate?->format;

                if ($format instanceof CompetitionTemplateFormat) {
                    $component->state($format->value);
                }
            })
            ->visible(fn (Get $get): bool => $this->isLeagueCompetition() && $get('league_flow') === 'playoff')
            ->disabled(fn (?CompetitionCategory $record): bool => $this->isPhaseSetupLocked($record));
    }

    private function thirdPlaceMatchField(): Toggle
    {
        return Toggle::make('has_third_place_match')
            ->label('Perebutan juara 3')
            ->helperText('Dua tim yang kalah di semifinal bertanding sekali untuk menentukan juara 3. Berlaku kalau ada minimal 4 tim.')
            ->default(true)
            ->visible(fn (Get $get): bool => $this->isCupCompetition() || $get('league_flow') === 'playoff')
            ->disabled(fn (?CompetitionCategory $record): bool => $record?->bracket()->exists() ?? false);
    }

    private function teamLimitPresetField(): Select
    {
        return Select::make('team_limit_preset')
            ->label('Maksimal tim terdaftar')
            ->options(fn (Get $get): array => self::buildPresetOptions(
                $this->teamLimitPresets($get('cup_flow') === 'group_knockout'),
                'tim',
                includeUnlimitedAndCustom: $this->isLeagueCompetition(),
                includeCustomOnly: $this->isGroupCupFlow($get),
            ))
            ->default(fn (): ?string => $this->isLeagueCompetition() ? 'unlimited' : null)
            ->selectablePlaceholder(fn (): bool => $this->isCupCompetition())
            ->live()
            ->dehydrated(false)
            ->required(fn (): bool => $this->isCupCompetition())
            ->visible(fn (): bool => $this->isCupOrLeagueCompetition())
            ->disabled(fn (?CompetitionCategory $record): bool => $record?->bracket()->exists() ?? false)
            ->afterStateHydrated(function (Select $component, ?CompetitionCategory $record): void {
                $component->state(self::resolvePresetState(
                    $record?->team_limit,
                    $this->teamLimitPresets($record?->uses_group_stage === true),
                    allowUnlimitedAndCustom: $this->isLeagueCompetition(),
                    allowCustomOnly: $record?->uses_group_stage === true,
                ));
            })
            ->afterStateUpdated(function (?string $state, Set $set): void {
                if ($state === null || $state === '' || $state === 'unlimited') {
                    $set('team_limit', null);

                    return;
                }

                if ($state !== 'custom' && ctype_digit($state)) {
                    $set('team_limit', (int) $state);
                }
            })
            ->helperText(fn (): string => $this->isCupCompetition()
                ? 'Batas pendaftaran tim untuk kelompok usia ini.'
                : 'Pilih jumlah maksimal tim Liga yang umum digunakan, pilih Input manual untuk angka lain (minimal 2), atau kosongkan / isi 0 untuk unlimited.');
    }

    private function teamLimitField(): TextInput
    {
        return TextInput::make('team_limit')
            ->label('Jumlah maksimal tim (input manual)')
            ->numeric()
            ->integer()
            ->minValue(0)
            ->placeholder('Kosongkan atau isi 0 untuk unlimited')
            ->helperText('Kosongkan atau isi 0 untuk unlimited, atau masukkan minimal 2 tim untuk Liga.')
            ->rule(function (): Closure {
                return function (string $attribute, mixed $value, Closure $fail): void {
                    if ($this->isCupCompetition()) {
                        if (! is_numeric($value) || (int) $value < 4) {
                            $fail('Batas tim CUP dengan fase grup minimal 4 tim.');
                        }

                        return;
                    }

                    if (! $this->isLeagueCompetition() || $value === null || $value === '' || ! is_numeric($value)) {
                        return;
                    }

                    $intValue = (int) $value;

                    if ($intValue > 0 && $intValue < 2) {
                        $fail('Batas tim Liga minimal 2 tim, atau kosongkan / isi 0 untuk unlimited.');
                    }
                };
            })
            ->visible(fn (Get $get): bool => ($this->isLeagueCompetition() || $this->isGroupCupFlow($get)) && $get('team_limit_preset') === 'custom')
            ->dehydratedWhenHidden()
            ->dehydrateStateUsing(fn (mixed $state, Get $get): ?int => self::resolveDehydratedLimit($get('team_limit_preset'), $state));
    }

    private function isCupCompetition(): bool
    {
        return $this->getOwnerRecord() instanceof Competition
            && $this->getOwnerRecord()->type === CompetitionType::Tournament;
    }

    private function isLeagueCompetition(): bool
    {
        return $this->getOwnerRecord() instanceof Competition
            && $this->getOwnerRecord()->type === CompetitionType::League;
    }

    private function isGroupCupFlow(Get $get): bool
    {
        return $this->isCupCompetition() && $get('cup_flow') === 'group_knockout';
    }

    private function isCupOrLeagueCompetition(): bool
    {
        return $this->isCupCompetition() || $this->isLeagueCompetition();
    }

    /** @return array<string, string> */
    private function matchFormatOptions(): array
    {
        return $this->isCupCompetition()
            ? [
                CompetitionTemplateFormat::SingleMatch->value => '1 laga — kalah langsung gugur',
                CompetitionTemplateFormat::HomeAway->value => '2 leg kandang-tandang — pemenang dari skor agregat',
            ]
            : [
                CompetitionTemplateFormat::LeagueSingleRound->value => '1× (satu putaran)',
                CompetitionTemplateFormat::LeagueHomeAway->value => '2× (kandang dan tandang)',
            ];
    }

    /**
     * Turns the plain-language match choice into the template the competition engines read.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolveMatchFormat(array $data): array
    {
        if (! array_key_exists('match_format', $data)) {
            return $data;
        }

        $format = CompetitionTemplateFormat::tryFrom((string) $data['match_format']);
        unset($data['match_format']);

        if ($format === null) {
            return $data;
        }

        $template = CompetitionTemplate::activeForFormat($format);

        if ($template === null && $this->isCupCompetition()) {
            throw ValidationException::withMessages([
                'match_format' => 'Pilihan format ini belum tersedia. Hubungi admin platform.',
            ]);
        }

        $data['competition_template_id'] = $template?->getKey();

        return $data;
    }

    /**
     * Turns the flow choices ("Liga saja / Liga lalu playoff", "Knockout langsung / Fase grup lalu knockout") into the qualifier count and phase template.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolveFlow(array $data): array
    {
        $playoffFormat = $data['playoff_match_format'] ?? null;
        $groupFormat = $data['group_match_format'] ?? null;
        unset($data['playoff_match_format'], $data['group_match_format']);

        if (array_key_exists('cup_flow', $data)) {
            return $this->resolveCupFlow($data, $groupFormat);
        }

        if (! array_key_exists('league_flow', $data)) {
            return $data;
        }

        $flow = $data['league_flow'];
        unset($data['league_flow']);

        if ($flow !== 'playoff') {
            $data['knockout_qualifier_count'] = null;
            $data['phase_template_id'] = null;

            return $data;
        }

        $format = CompetitionTemplateFormat::tryFrom((string) $playoffFormat) ?? CompetitionTemplateFormat::SingleMatch;
        $template = CompetitionTemplate::activeForFormat($format);

        if ($template === null) {
            throw ValidationException::withMessages([
                'playoff_match_format' => 'Pilihan format ini belum tersedia. Hubungi admin platform.',
            ]);
        }

        $data['phase_template_id'] = $template->getKey();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolveCupFlow(array $data, mixed $groupFormat): array
    {
        $flow = $data['cup_flow'];
        unset($data['cup_flow']);

        if ($flow !== 'group_knockout') {
            $data['uses_group_stage'] = false;
            $data['knockout_qualifier_count'] = null;
            $data['phase_template_id'] = null;

            return $data;
        }

        $format = CompetitionTemplateFormat::tryFrom((string) $groupFormat) ?? CompetitionTemplateFormat::LeagueSingleRound;
        $template = CompetitionTemplate::activeForFormat($format);

        if ($template === null) {
            throw ValidationException::withMessages([
                'group_match_format' => 'Pilihan format ini belum tersedia. Hubungi admin platform.',
            ]);
        }

        $data['uses_group_stage'] = true;
        $data['phase_template_id'] = $template->getKey();

        return $data;
    }

    private function isPhaseSetupLocked(?CompetitionCategory $record): bool
    {
        $owner = $this->getOwnerRecord();

        if ($owner instanceof Competition && ! in_array($owner->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true)) {
            return true;
        }

        return $record !== null && ($record->matches()->exists() || $record->bracket()->exists());
    }

    /** @return list<int> */
    private function teamLimitPresets(bool $groupStage = false): array
    {
        if ($groupStage) {
            return [4, 6, 8, 9, 10, 12, 15, 16, 18, 20, 24, 32, 48];
        }

        return $this->isCupCompetition()
            ? [2, 4, 8, 16, 32, 64]
            : [8, 10, 12, 14, 16, 18, 20];
    }

    /**
     * @param  list<int>  $presetSizes
     * @return array<int|string, string>
     */
    private static function buildPresetOptions(array $presetSizes, string $unit, bool $includeUnlimitedAndCustom, bool $includeCustomOnly = false): array
    {
        $options = $includeUnlimitedAndCustom
            ? ['unlimited' => 'Tidak dibatasi (Unlimited)']
            : [];

        foreach ($presetSizes as $size) {
            $options[(string) $size] = $size . ' ' . $unit;
        }

        if ($includeUnlimitedAndCustom || $includeCustomOnly) {
            $options['custom'] = 'Input manual';
        }

        return $options;
    }

    /** @param list<int> $presetSizes */
    private static function resolvePresetState(?int $value, array $presetSizes, bool $allowUnlimitedAndCustom, bool $allowCustomOnly = false): ?string
    {
        if ($value === null || $value <= 0) {
            return $allowUnlimitedAndCustom ? 'unlimited' : null;
        }

        if (in_array($value, $presetSizes, true)) {
            return (string) $value;
        }

        return $allowUnlimitedAndCustom || $allowCustomOnly ? 'custom' : null;
    }

    private static function resolveDehydratedLimit(mixed $preset, mixed $manualState): ?int
    {
        if ($preset === null || $preset === '' || $preset === 'unlimited') {
            return null;
        }

        if (is_string($preset) && $preset !== 'custom' && ctype_digit($preset)) {
            $presetValue = (int) $preset;

            return $presetValue > 0 ? $presetValue : null;
        }

        if ($manualState === null || $manualState === '' || ! is_numeric($manualState)) {
            return null;
        }

        $value = (int) $manualState;

        return $value > 0 ? $value : null;
    }
}
