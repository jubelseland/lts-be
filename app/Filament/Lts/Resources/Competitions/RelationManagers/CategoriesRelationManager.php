<?php

namespace App\Filament\Lts\Resources\Competitions\RelationManagers;

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Enums\StandingsTieBreaker;
use App\Filament\Lts\Pages\CompetitionBracket as CompetitionBracketPage;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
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
            Select::make('competition_template_id')
                ->label(fn (): string => $this->isCupCompetition() ? 'Template CUP' : 'Template Liga')
                ->relationship('competitionTemplate', 'name', modifyQueryUsing: fn (Builder $query): Builder => $query
                    ->where('is_active', true)
                    ->whereIn('format', $this->templateFormats()))
                ->searchable()
                ->preload()
                ->required(fn (): bool => $this->isCupCompetition())
                ->visible(fn (): bool => $this->isCupOrLeagueCompetition())
                ->disabled(fn (?CompetitionCategory $record): bool => $record?->bracket()->exists() ?? false)
                ->helperText(fn (): string => $this->isCupCompetition()
                    ? 'Pilih format knockout untuk kelompok usia ini.'
                    : 'Pilih satu putaran atau kandang-tandang untuk kelompok usia ini.'),
            Select::make('team_limit_preset')
                ->label('Maksimal tim terdaftar')
                ->options(fn (): array => self::buildPresetOptions(
                    $this->teamLimitPresets(),
                    'tim',
                    includeUnlimitedAndCustom: $this->isLeagueCompetition(),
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
                        $this->teamLimitPresets(),
                        allowUnlimitedAndCustom: $this->isLeagueCompetition(),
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
                    : 'Pilih jumlah maksimal tim Liga yang umum digunakan, pilih Input manual untuk angka lain (minimal 2), atau kosongkan / isi 0 untuk unlimited.'),
            TextInput::make('team_limit')
                ->label('Jumlah maksimal tim (input manual)')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->placeholder('Kosongkan atau isi 0 untuk unlimited')
                ->helperText('Kosongkan atau isi 0 untuk unlimited, atau masukkan minimal 2 tim untuk Liga.')
                ->rule(function (): Closure {
                    return function (string $attribute, mixed $value, Closure $fail): void {
                        if (! $this->isLeagueCompetition() || $value === null || $value === '' || ! is_numeric($value)) {
                            return;
                        }

                        $intValue = (int) $value;

                        if ($intValue > 0 && $intValue < 2) {
                            $fail('Batas tim Liga minimal 2 tim, atau kosongkan / isi 0 untuk unlimited.');
                        }
                    };
                })
                ->visible(fn (Get $get): bool => $this->isLeagueCompetition() && $get('team_limit_preset') === 'custom')
                ->dehydratedWhenHidden()
                ->dehydrateStateUsing(fn (mixed $state, Get $get): ?int => self::resolveDehydratedLimit($get('team_limit_preset'), $state)),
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
            Section::make('Aturan Klasemen')->schema([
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
                ->disabled(fn (): bool => ! ($this->getOwnerRecord() instanceof Competition
                    && in_array($this->getOwnerRecord()->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true))),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('ageGroup.name')->label('Kelompok usia')->searchable()->sortable(),
            TextColumn::make('code')->label('Kode')->placeholder('—'),
            TextColumn::make('competitionTemplate.name')->label('Template')->placeholder('—'),
            TextColumn::make('team_limit')->label('Batas tim')->formatStateUsing(
                fn (?int $state): string => $state === null
                    ? ($this->isLeagueCompetition() ? 'Unlimited' : '—')
                    : $state . ' tim',
            ),
            TextColumn::make('sort_order')->label('Urutan')->sortable(),
            TextColumn::make('is_active')->label('Status')->badge()
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
        ])->headerActions([
            CreateAction::make()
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

                            $first ??= $category;
                        }

                        if ($first === null) {
                            throw ValidationException::withMessages([
                                'competition_age_group_ids' => 'Pilih minimal satu kelompok usia.',
                            ]);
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
            Action::make('viewBracket')
                ->label(fn (CompetitionCategory $record): string => $record->bracket()->exists() ? 'Lihat bagan' : 'Buat bagan')
                ->icon('heroicon-o-squares-2x2')
                ->url(fn (CompetitionCategory $record): string => CompetitionBracketPage::getUrl(['category' => $record->getKey()], panel: 'lts'))
                ->visible(fn (): bool => $this->isCupCompetition()),
            EditAction::make(),
        ])
            ->emptyStateHeading('Belum ada kelompok usia')
            ->emptyStateDescription('Tambahkan kelompok usia untuk kompetisi ini.');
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

    private function isCupOrLeagueCompetition(): bool
    {
        return $this->isCupCompetition() || $this->isLeagueCompetition();
    }

    /** @return list<string> */
    private function templateFormats(): array
    {
        return $this->isCupCompetition()
            ? ['single_match', 'home_away']
            : ['league_single_round', 'league_home_away'];
    }

    /** @return list<int> */
    private function teamLimitPresets(): array
    {
        return $this->isCupCompetition()
            ? [2, 4, 8, 16, 32, 64]
            : [8, 10, 12, 14, 16, 18, 20];
    }

    /**
     * @param  list<int>  $presetSizes
     * @return array<int|string, string>
     */
    private static function buildPresetOptions(array $presetSizes, string $unit, bool $includeUnlimitedAndCustom): array
    {
        $options = $includeUnlimitedAndCustom
            ? ['unlimited' => 'Tidak dibatasi (Unlimited)']
            : [];

        foreach ($presetSizes as $size) {
            $options[(string) $size] = $size . ' ' . $unit;
        }

        if ($includeUnlimitedAndCustom) {
            $options['custom'] = 'Input manual';
        }

        return $options;
    }

    /** @param list<int> $presetSizes */
    private static function resolvePresetState(?int $value, array $presetSizes, bool $allowUnlimitedAndCustom): ?string
    {
        if ($value === null || $value <= 0) {
            return $allowUnlimitedAndCustom ? 'unlimited' : null;
        }

        if (in_array($value, $presetSizes, true)) {
            return (string) $value;
        }

        return $allowUnlimitedAndCustom ? 'custom' : null;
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
