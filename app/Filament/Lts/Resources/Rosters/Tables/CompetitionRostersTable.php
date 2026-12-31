<?php

namespace App\Filament\Lts\Resources\Rosters\Tables;

use App\Enums\CompetitionRosterStatus;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Services\CompetitionRosterEligibilityService;
use App\Services\CompetitionRosterService;
use App\Support\ActionRejectionNotice;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component as LivewireComponent;
use Throwable;

class CompetitionRostersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('entry.category.competition.name')->label('Kompetisi')->searchable()->sortable()->wrap(),
                TextColumn::make('entry.category.name')->label('Kelompok usia')->searchable()->sortable(),
                TextColumn::make('entry.participant_label')
                    ->label('Tim - SSB')
                    ->state(fn (CompetitionRoster $record): string => $record->entry->participantLabel())
                    ->wrap(),
                TextColumn::make('student.name')->label('Siswa')->state(fn (CompetitionRoster $record): string => $record->studentName() ?: '—')->searchable()->sortable()->wrap(),
                TextColumn::make('jersey_number')->label('No.')->placeholder('—'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (CompetitionRosterStatus $state): string => $state->getLabel())
                    ->color(fn (CompetitionRosterStatus $state): string => $state->getColor()),
                TextColumn::make('reviewed_at')->label('Ditinjau')->dateTime('d M Y H:i')->placeholder('—')->toggleable(),
            ])
            ->filters([
                self::periodFilter(),
                SelectFilter::make('status')->label('Status')->options(CompetitionRosterStatus::class),
                SelectFilter::make('competition')->label('Kompetisi')->relationship('entry.category.competition', 'name')->searchable()->preload(),
                SelectFilter::make('age_group')->label('Kelompok usia')->relationship(
                    'entry.category.ageGroup',
                    'name',
                    modifyQueryUsing: fn (Builder $query): Builder => $query->distinct(),
                )->searchable()->preload(),
                SelectFilter::make('entry')->label('Peserta')->relationship('entry', 'display_name', fn (Builder $query): Builder => $query->with(['tournamentTeam', 'tenant']))->getOptionLabelFromRecordUsing(fn (CompetitionEntry $record): string => $record->participantLabel())->searchable()->preload(),
                SelectFilter::make('tenant')->label('SSB')->relationship('entry.tenant', 'name')->searchable()->preload(),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 5])
            ->deferFilters(false)
            ->recordActions([
                Action::make('verify')->label('Verifikasi')->color('success')->requiresConfirmation()
                    ->schema([Textarea::make('verification_notes')->label('Catatan verifikasi')->rows(3)->maxLength(3000)])
                    ->visible(fn (CompetitionRoster $record): bool => $record->status === CompetitionRosterStatus::Pending
                        && (auth('lts')->user()?->hasPermission('rosters.verify') ?? false))
                    ->action(function (Action $action, CompetitionRoster $record, array $data, CompetitionRosterService $service, LivewireComponent $livewire): void {
                        $actor = auth('lts')->user();
                        abort_unless($actor instanceof LtsUser, 403);
                        ActionRejectionNotice::guard($action, 'Roster tidak dapat diverifikasi', fn () => $service->verify($record, $actor, $data['verification_notes'] ?? null));
                        $livewire->dispatch('competition-roster-updated');
                        Notification::make()->success()->title('Roster diverifikasi')->send();
                    }),
                Action::make('reject')->label('Tolak')->color('danger')->schema([
                    Textarea::make('rejection_reason')->label('Alasan penolakan')->required()->minLength(3)->maxLength(5000)->rows(3),
                ])->visible(fn (CompetitionRoster $record): bool => $record->status === CompetitionRosterStatus::Pending
                    && (auth('lts')->user()?->hasPermission('rosters.verify') ?? false))
                    ->action(function (Action $action, CompetitionRoster $record, array $data, CompetitionRosterService $service, LivewireComponent $livewire): void {
                        $actor = auth('lts')->user();
                        abort_unless($actor instanceof LtsUser, 403);
                        ActionRejectionNotice::guard($action, 'Roster tidak dapat ditolak', fn () => $service->reject($record, $actor, $data['rejection_reason']));
                        $livewire->dispatch('competition-roster-updated');
                        Notification::make()->success()->title('Roster ditolak')->send();
                    }),
                Action::make('withdraw')
                    ->label('Tarik roster')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->iconButton()
                    ->tooltip('Tarik roster: keluarkan pemain dari roster kompetisi disertai alasan penarikan.')
                    ->color('warning')
                    ->schema([
                        Textarea::make('withdrawal_reason')->label('Alasan penarikan')->required()->minLength(3)->maxLength(5000)->rows(3),
                    ])
                    ->visible(fn (CompetitionRoster $record): bool => in_array($record->status, [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified], true)
                        && (auth('lts')->user()?->hasPermission('rosters.manage') ?? false))
                    ->action(function (Action $action, CompetitionRoster $record, array $data, CompetitionRosterService $service, LivewireComponent $livewire): void {
                        $actor = auth('lts')->user();
                        abort_unless($actor instanceof LtsUser, 403);
                        ActionRejectionNotice::guard($action, 'Roster tidak dapat ditarik', fn () => $service->withdraw($record, $actor, $data['withdrawal_reason']));
                        $livewire->dispatch('competition-roster-updated');
                        Notification::make()->success()->title('Roster ditarik')->send();
                    }),
                Action::make('eligibility')
                    ->label('Kelayakan')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->iconButton()
                    ->tooltip('Cek kelayakan: periksa status peserta, keaktifan siswa, kelompok usia, dan kuota roster.')
                    ->color('gray')
                    ->modalSubmitAction(false)
                    ->visible(fn (): bool => auth('lts')->user()?->hasAnyPermission('rosters.manage', 'rosters.verify') ?? false)
                    ->schema([Textarea::make('eligibility')->label('Hasil pemeriksaan')->disabled()->dehydrated(false)->rows(6)])
                    ->fillForm(function (CompetitionRoster $record, CompetitionRosterEligibilityService $service): array {
                        $result = $service->check($record->entry, $record->student, $record);
                        $category = $record->entry->category;
                        $activeCount = CompetitionRoster::query()
                            ->where('competition_entry_id', $record->competition_entry_id)
                            ->whereIn('status', [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified])
                            ->count();
                        $capacity = $category->max_roster_size === null
                            ? $activeCount . ' pemain; tanpa batas yang diatur'
                            : $activeCount . ' dari ' . $category->max_roster_size . ' pemain';
                        $lines = [
                            'Peserta: ' . $record->entry->status->getLabel(),
                            'Siswa: ' . ($record->student->registration_status === 'accepted' && $record->student->player_status === 'active' ? 'aktif' : 'nonaktif'),
                            'Kelompok usia tim: ' . ($category->ageGroup?->name ?? 'belum diatur'),
                            'Asal siswa: ' . ($result->eligible ? 'terdaftar pada roster tim turnamen' : 'tidak terdaftar pada roster tim turnamen'),
                            'Kapasitas roster: ' . $capacity,
                        ];

                        $lines[] = $result->eligible
                            ? 'Pemeriksaan kelayakan: lulus.'
                            : 'Perlu ditinjau: ' . implode(' ', $result->failureMessages());

                        return ['eligibility' => implode("\n", $lines)];
                    }),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('COALESCE(competition_rosters.reviewed_at, competition_rosters.created_at) DESC')
                ->orderByDesc('competition_rosters.created_at')
                ->orderByDesc('competition_rosters.id'))
            ->emptyStateHeading('Belum ada roster pemain')
            ->emptyStateDescription('Roster tim turnamen SSB akan tercatat di sini setelah pendaftaran kompetisi diajukan.');
    }

    private static function periodFilter(): Filter
    {
        return Filter::make('period')
            ->label('Periode')
            ->columnSpanFull()
            ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
            ->schema([
                Select::make('mode')
                    ->label('Filter periode')
                    ->options([
                        'month' => 'Per bulan',
                        'year' => 'Per tahun',
                        'custom' => 'Rentang tanggal',
                        'all' => 'Semua periode',
                    ])
                    ->default('month')
                    ->selectablePlaceholder(false)
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                        $now = CarbonImmutable::now();

                        if ($state === 'month') {
                            $set('month', filled($get('month')) ? (int) $get('month') : $now->month);
                            $set('year', filled($get('year')) ? (int) $get('year') : $now->year);
                            $set('date_from', null);
                            $set('date_until', null);

                            return;
                        }

                        if ($state === 'year') {
                            $set('year', filled($get('year')) ? (int) $get('year') : $now->year);
                            $set('date_from', null);
                            $set('date_until', null);

                            return;
                        }

                        if ($state === 'all') {
                            $set('date_from', null);
                            $set('date_until', null);
                        }
                    }),
                Select::make('month')
                    ->label('Bulan')
                    ->options(self::monthOptions())
                    ->default(fn (): int => CarbonImmutable::now()->month)
                    ->selectablePlaceholder(false)
                    ->visible(fn (Get $get): bool => ($get('mode') ?? 'month') === 'month'),
                Select::make('year')
                    ->label('Tahun')
                    ->options(fn (): array => self::yearOptions())
                    ->default(fn (): int => CarbonImmutable::now()->year)
                    ->selectablePlaceholder(false)
                    ->visible(fn (Get $get): bool => in_array($get('mode') ?? 'month', ['month', 'year'], true)),
                DatePicker::make('date_from')
                    ->label('Dari tanggal')
                    ->native(false)
                    ->visible(fn (Get $get): bool => ($get('mode') ?? 'month') === 'custom'),
                DatePicker::make('date_until')
                    ->label('Sampai tanggal')
                    ->native(false)
                    ->afterOrEqual('date_from')
                    ->visible(fn (Get $get): bool => ($get('mode') ?? 'month') === 'custom'),
            ])
            ->query(fn (Builder $query, array $data): Builder => self::applyPeriodFilter($query, $data))
            ->indicateUsing(fn (array $data): array => self::periodIndicators($data));
    }

    /**
     * @param  Builder<CompetitionRoster>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<CompetitionRoster>
     */
    private static function applyPeriodFilter(Builder $query, array $data): Builder
    {
        $mode = (string) ($data['mode'] ?? 'month');

        if ($mode === 'all') {
            return $query;
        }

        [$from, $until] = self::resolvePeriodBounds($mode, $data);

        if ($from !== null) {
            $query->where(function (Builder $dateQuery) use ($from): void {
                $dateQuery->where('competition_rosters.reviewed_at', '>=', $from)
                    ->orWhere(fn (Builder $fallbackQuery): Builder => $fallbackQuery
                        ->whereNull('competition_rosters.reviewed_at')
                        ->where('competition_rosters.created_at', '>=', $from));
            });
        }

        if ($until !== null) {
            $query->where(function (Builder $dateQuery) use ($until): void {
                $dateQuery->where('competition_rosters.reviewed_at', '<=', $until)
                    ->orWhere(fn (Builder $fallbackQuery): Builder => $fallbackQuery
                        ->whereNull('competition_rosters.reviewed_at')
                        ->where('competition_rosters.created_at', '<=', $until));
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private static function resolvePeriodBounds(string $mode, array $data): array
    {
        $now = CarbonImmutable::now();

        if ($mode === 'custom') {
            $from = self::parseDate($data['date_from'] ?? null)?->startOfDay();
            $until = self::parseDate($data['date_until'] ?? null)?->endOfDay();

            if ($from !== null && $until !== null && $from->greaterThan($until)) {
                [$from, $until] = [$until->startOfDay(), $from->endOfDay()];
            }

            return [$from, $until];
        }

        $year = self::normalizedYear($data['year'] ?? null, $now->year);

        if ($mode === 'year') {
            $start = CarbonImmutable::create($year, 1, 1)?->startOfYear()->startOfDay() ?? $now->startOfYear()->startOfDay();

            return [$start, $start->endOfYear()->endOfDay()];
        }

        $month = self::normalizedMonth($data['month'] ?? null, $now->month);
        $start = CarbonImmutable::create($year, $month, 1)?->startOfMonth()->startOfDay() ?? $now->startOfMonth()->startOfDay();

        return [$start, $start->endOfMonth()->endOfDay()];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, Indicator>
     */
    private static function periodIndicators(array $data): array
    {
        $mode = (string) ($data['mode'] ?? 'month');

        if ($mode === 'all') {
            return [];
        }

        $now = CarbonImmutable::now();

        if ($mode === 'custom') {
            $from = $data['date_from'] ?? null;
            $until = $data['date_until'] ?? null;

            if (blank($from) && blank($until)) {
                return [];
            }

            return [
                Indicator::make('Periode: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')),
            ];
        }

        $year = self::normalizedYear($data['year'] ?? null, $now->year);

        if ($mode === 'year') {
            return [
                Indicator::make("Periode: Tahun {$year}"),
            ];
        }

        $month = self::normalizedMonth($data['month'] ?? null, $now->month);
        $monthLabel = self::monthOptions()[$month] ?? (string) $month;
        $isDefaultMonth = $month === $now->month && $year === $now->year;

        return [
            Indicator::make("Periode: {$monthLabel} {$year}")->removable(! $isDefaultMonth),
        ];
    }

    /** @return array<int, string> */
    private static function monthOptions(): array
    {
        return [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];
    }

    /** @return array<int, string> */
    private static function yearOptions(): array
    {
        $nowYear = CarbonImmutable::now()->year;
        $bounds = CompetitionRoster::query()
            ->selectRaw('MIN(COALESCE(reviewed_at, created_at)) as min_date, MAX(COALESCE(reviewed_at, created_at)) as max_date')
            ->first();
        $minDate = $bounds?->getAttribute('min_date');
        $maxDate = $bounds?->getAttribute('max_date');

        $minYear = filled($minDate)
            ? min($nowYear - 2, CarbonImmutable::parse((string) $minDate)->year)
            : $nowYear - 2;
        $maxYear = filled($maxDate)
            ? max($nowYear + 1, CarbonImmutable::parse((string) $maxDate)->year)
            : $nowYear + 1;

        $years = [];

        for ($year = $maxYear; $year >= $minYear; $year--) {
            $years[$year] = (string) $year;
        }

        return $years;
    }

    private static function normalizedYear(mixed $value, int $fallback): int
    {
        if (is_numeric($value)) {
            $year = (int) $value;

            if ($year >= 2000 && $year <= 2100) {
                return $year;
            }
        }

        return $fallback;
    }

    private static function normalizedMonth(mixed $value, int $fallback): int
    {
        if (is_numeric($value)) {
            $month = (int) $value;

            if ($month >= 1 && $month <= 12) {
                return $month;
            }
        }

        return $fallback;
    }

    private static function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
