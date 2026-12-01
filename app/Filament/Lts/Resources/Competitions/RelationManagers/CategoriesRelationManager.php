<?php

namespace App\Filament\Lts\Resources\Competitions\RelationManagers;

use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Enums\StandingsTieBreaker;
use App\Filament\Lts\Pages\CompetitionBracket as CompetitionBracketPage;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionGroup;
use App\Models\CompetitionRound;
use App\Models\LtsUser;
use App\Services\CompetitionGroupService;
use App\Services\CompetitionRoundService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
            Select::make('competition_age_group_id')
                ->label('Kelompok usia')
                ->relationship('ageGroup', 'name')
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
                ->required(),
            TextInput::make('code')->label('Kode otomatis')->readOnly()->maxLength(40)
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
            Select::make('team_limit')
                ->label('Maksimal tim terdaftar')
                ->options([2 => '2 tim', 4 => '4 tim', 8 => '8 tim', 16 => '16 tim', 32 => '32 tim', 64 => '64 tim'])
                ->required(fn (): bool => $this->isCupCompetition())
                ->visible(fn (): bool => $this->isCupCompetition())
                ->disabled(fn (?CompetitionCategory $record): bool => $record?->bracket()->exists() ?? false)
                ->helperText('Batas pendaftaran tim untuk kelompok usia ini.'),
            Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(2000)->columnSpanFull(),
            Section::make('Aturan Roster / Kelayakan')->schema([
                TextInput::make('max_roster_size')->label('Maksimal pemain per tim')->numeric()->integer()->minValue(1)
                    ->helperText('Jumlah maksimal pemain yang dapat didaftarkan dalam roster satu tim untuk kelompok usia ini. Kosongkan jika tidak dibatasi.'),
            ])->columns(1)->columnSpanFull(),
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
            TextColumn::make('team_limit')->label('Batas tim')->formatStateUsing(fn (?int $state): string => $state === null ? '—' : $state . ' tim'),
            TextColumn::make('sort_order')->label('Urutan')->sortable(),
            TextColumn::make('is_active')->label('Status')->badge()
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
        ])->headerActions([CreateAction::make()])->recordActions([
            Action::make('viewBracket')
                ->label(fn (CompetitionCategory $record): string => $record->bracket()->exists() ? 'Lihat bagan' : 'Buat bagan')
                ->icon('heroicon-o-squares-2x2')
                ->url(fn (CompetitionCategory $record): string => CompetitionBracketPage::getUrl(['category' => $record->getKey()], panel: 'lts'))
                ->visible(fn (): bool => $this->isCupCompetition()),
            Action::make('createGroup')
                ->label('Buat grup')
                ->icon('heroicon-o-plus')
                ->schema([
                    TextInput::make('name')->label('Nama grup')->required()->maxLength(120),
                ])
                ->visible(fn (): bool => ! $this->isReadOnly()
                    && ! $this->isCupCompetition()
                    && $this->getOwnerRecord() instanceof Competition
                    && in_array($this->getOwnerRecord()->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true))
                ->action(function (CompetitionCategory $record, array $data, CompetitionGroupService $service): void {
                    $actor = auth('lts')->user();
                    abort_unless($actor instanceof LtsUser, 403);

                    $nextSortOrder = (int) CompetitionGroup::query()
                        ->where('competition_category_id', $record->getKey())
                        ->max('sort_order') + 1;

                    $service->create($record, $data['name'], null, $nextSortOrder, $actor);

                    Notification::make()->success()->title('Grup berhasil dibuat')->send();
                }),
            Action::make('createRound')
                ->label('Buat babak')
                ->icon('heroicon-o-plus')
                ->schema([
                    TextInput::make('name')->label('Nama babak')->required()->maxLength(120),
                ])
                ->visible(fn (): bool => ! $this->isReadOnly()
                    && ! $this->isCupCompetition()
                    && $this->getOwnerRecord() instanceof Competition
                    && in_array($this->getOwnerRecord()->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true))
                ->action(function (CompetitionCategory $record, array $data, CompetitionRoundService $service): void {
                    $actor = auth('lts')->user();
                    abort_unless($actor instanceof LtsUser, 403);

                    $nextSortOrder = (int) CompetitionRound::query()
                        ->where('competition_category_id', $record->getKey())
                        ->max('sort_order') + 1;

                    $service->create($record, $data['name'], null, CompetitionRoundKind::Knockout, $nextSortOrder, null, $actor);

                    Notification::make()->success()->title('Babak berhasil dibuat')->send();
                }),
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
}
