<?php

namespace App\Support;

use App\Enums\MatchEventType;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Services\MatchEventScoreProjection;
use App\Services\MatchEventService;
use BackedEnum;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class MatchResultFormSupport
{
    /** @var list<string> */
    private const FORM_FIELDS = [
        'actual_started_at',
        'actual_ended_at',
        'home_score',
        'away_score',
        'extra_time_played',
        'penalties_played',
        'home_penalty_score',
        'away_penalty_score',
        'evidence_path',
        'discrepancy_reason',
        'notes',
        'events',
        'goals',
        'kickoff_at',
        'kickoff_date',
        'kickoff_time',
        'venue_id',
        'matchday',
        'reason',
    ];

    /** @var array<string, string> */
    private const FIELD_ALIASES = [
        'reopen_reason' => 'reason',
        'result' => 'penalties_played',
        'decision_method' => 'penalties_played',
    ];

    /**
     * Menampilkan pesan error service pada field modal yang tepat, lalu juga lewat notifikasi
     * agar tetap terlihat walaupun field-nya berada di luar area modal yang sedang terlihat.
     *
     * @param  array<string, string>  $aliases  Pemetaan tambahan dari key error service ke nama field modal.
     */
    public static function throwWithNotification(ValidationException $exception, string $title, array $aliases = []): never
    {
        $errors = $exception->errors();
        $firstMessage = collect($errors)->flatten()->first();

        Notification::make()
            ->danger()
            ->title($title)
            ->body(is_string($firstMessage) && $firstMessage !== '' ? $firstMessage : 'Periksa kembali data yang diisikan.')
            ->send();

        throw ValidationException::withMessages(self::mapToMountedAction($errors, $aliases));
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, string>  $aliases
     * @return array<string, list<string>>
     */
    public static function mapToMountedAction(array $errors, array $aliases = []): array
    {
        $mapped = [];

        foreach ($errors as $key => $messages) {
            $field = $aliases[$key] ?? self::FIELD_ALIASES[$key] ?? $key;

            if (str_starts_with($key, 'mountedActions.')) {
                $mapped[$key] = $messages;
            } elseif (in_array($field, self::FORM_FIELDS, true)) {
                $mapped["mountedActions.0.data.{$field}"] = $messages;
            } else {
                $mapped[$key] = $messages;
            }
        }

        return $mapped;
    }

    /**
     * Skor dari kronologi ditambah gol yang sedang diisi pada form (belum tersimpan).
     *
     * @return array{home: int, away: int}
     */
    public static function recordedScore(CompetitionMatch $record, Get $get, string $repeaterKey = 'goals'): array
    {
        return self::scoreWithPendingGoals($record, (array) $get($repeaterKey));
    }

    /**
     * @param  array<array-key, mixed>  $pendingGoals  Item repeater gol; gol dihitung untuk tim yang dipilih (termasuk gol bunuh diri).
     * @return array{home: int, away: int}
     */
    public static function scoreWithPendingGoals(CompetitionMatch $record, array $pendingGoals): array
    {
        $score = app(MatchEventScoreProjection::class)->forMatch($record);
        $home = $score['home_goals'];
        $away = $score['away_goals'];

        foreach ($pendingGoals as $goal) {
            $type = is_array($goal) ? ($goal['type'] ?? 'goal') : 'goal';
            $type = $type instanceof BackedEnum ? $type->value : $type;

            if (! in_array($type, [MatchEventType::Goal->value, MatchEventType::OwnGoal->value], true)) {
                continue;
            }

            $entryId = (string) (is_array($goal) ? ($goal['competition_entry_id'] ?? '') : '');

            if ($entryId === (string) $record->home_entry_id) {
                $home++;
            } elseif ($entryId === (string) $record->away_entry_id) {
                $away++;
            }
        }

        return ['home' => $home, 'away' => $away];
    }

    /**
     * Pratinjau skor akhir: tim kandang, skor, dan tim tandang. Berubah langsung saat gol ditambahkan.
     */
    public static function scorePreview(CompetitionMatch $record): Placeholder
    {
        return Placeholder::make('score_preview')
            ->label('Skor akhir')
            ->content(function (Get $get) use ($record): HtmlString {
                $recorded = self::recordedScore($record, $get);
                $existing = app(MatchEventScoreProjection::class)->forMatch($record);
                $added = ($recorded['home'] - $existing['home_goals']) + ($recorded['away'] - $existing['away_goals']);
                $home = e($record->homeEntry?->participantLabel() ?? 'Tim kandang');
                $away = e($record->awayEntry?->participantLabel() ?? 'Tim tandang');
                $note = e('Skor dihitung otomatis dari kronologi gol: ' . ($existing['home_goals'] + $existing['away_goals']) . ' gol tercatat'
                    . ($added > 0 ? ' + ' . $added . ' gol baru yang Anda tambahkan di bawah.' : '. Tambahkan gol yang belum tercatat di bawah.'));

                return new HtmlString(
                    '<div style="display:flex;align-items:center;justify-content:center;gap:1rem;padding:.75rem 0;">'
                    . '<div style="flex:1;text-align:right;font-weight:600;">' . $home . '</div>'
                    . '<div style="font-size:2rem;font-weight:700;white-space:nowrap;">' . $recorded['home'] . ' – ' . $recorded['away'] . '</div>'
                    . '<div style="flex:1;text-align:left;font-weight:600;">' . $away . '</div>'
                    . '</div>'
                    . '<div style="text-align:center;font-size:.875rem;opacity:.7;">' . $note . '</div>'
                );
            })
            ->columnSpanFull();
    }

    /**
     * Pratinjau pertandingan berlangsung: skor sementara dan daftar gol/kartu yang sedang diisi pada repeater `events`.
     */
    public static function liveEventsPreview(CompetitionMatch $record, string $repeaterKey = 'events'): Placeholder
    {
        return Placeholder::make('live_events_preview')
            ->label('Pratinjau pertandingan')
            ->content(function (Get $get) use ($record, $repeaterKey): HtmlString {
                $items = collect((array) $get($repeaterKey))
                    ->filter(fn (mixed $item): bool => is_array($item))
                    ->map(function (array $item): array {
                        $type = $item['type'] ?? null;
                        $item['type'] = $type instanceof BackedEnum ? $type->value : (string) $type;

                        return $item;
                    })
                    ->values();
                $score = self::recordedScore($record, $get, $repeaterKey);
                $rosterNames = CompetitionRoster::query()
                    ->whereKey($items->pluck('competition_roster_id')->filter(fn (mixed $id): bool => is_string($id) && $id !== '')->all())
                    ->with('student')
                    ->get()
                    ->mapWithKeys(fn (CompetitionRoster $roster): array => [$roster->getKey() => $roster->studentName()]);
                $home = e($record->homeEntry?->participantLabel() ?? 'Tim kandang');
                $away = e($record->awayEntry?->participantLabel() ?? 'Tim tandang');
                $offsets = ['regular_time' => 0, 'extra_time_first' => 90, 'extra_time_second' => 105];
                $rows = $items
                    ->filter(fn (array $item): bool => filled($item['type']) && filled($item['competition_entry_id'] ?? null))
                    ->sortBy(fn (array $item): int => ($offsets[$item['period'] ?? 'regular_time'] ?? 0) + (int) ($item['minute'] ?? 0))
                    ->map(function (array $item) use ($record, $rosterNames): string {
                        $isHome = (string) $item['competition_entry_id'] === (string) $record->home_entry_id;
                        $name = e($rosterNames[$item['competition_roster_id'] ?? ''] ?? 'Pemain belum dipilih');
                        $minute = filled($item['minute'] ?? null)
                            ? e($item['minute'] . "\u{2032}" . (filled($item['stoppage_minute'] ?? null) ? '+' . $item['stoppage_minute'] : ''))
                            : '–';
                        $suffix = $item['type'] === MatchEventType::OwnGoal->value ? ' (b.d.)' : '';
                        $text = '<span style="font-weight:600;">' . $name . '</span> <span style="opacity:.6;font-size:.8rem;">' . $minute . e($suffix) . '</span>';
                        $label = self::previewIcon($item['type']);

                        return '<div style="display:grid;grid-template-columns:minmax(0,1fr) 2rem minmax(0,1fr);gap:.5rem;align-items:center;padding:.25rem 0;font-size:.9rem;">'
                            . '<div style="text-align:left;">' . ($isHome ? $text : '') . '</div>'
                            . '<div style="display:flex;justify-content:center;">' . $label . '</div>'
                            . '<div style="text-align:right;">' . ($isHome ? '' : $text) . '</div>'
                            . '</div>';
                    })
                    ->implode('');

                return new HtmlString(
                    '<div style="display:flex;align-items:center;justify-content:center;gap:1rem;padding:.5rem 0;">'
                    . '<div style="flex:1;text-align:right;font-weight:600;">' . $home . '</div>'
                    . '<div style="font-size:2rem;font-weight:700;white-space:nowrap;">' . $score['home'] . ' – ' . $score['away'] . '</div>'
                    . '<div style="flex:1;text-align:left;font-weight:600;">' . $away . '</div>'
                    . '</div>'
                    . ($rows !== ''
                        ? '<div style="margin-top:.5rem;padding:.5rem .75rem;border-radius:.75rem;background:rgba(127,127,127,.08);">' . $rows . '</div>'
                        : '<div style="text-align:center;font-size:.875rem;opacity:.7;">Belum ada gol atau kartu. Tambahkan kejadian di bawah untuk melihat pratinjaunya.</div>'),
                );
            })
            ->columnSpanFull();
    }

    private static function previewIcon(string $type): string
    {
        $card = fn (string $fill, string $stroke): string => '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><rect x="7" y="4" width="10" height="16" rx="1.8" fill="' . $fill . '" stroke="' . $stroke . '"/></svg>';

        return match ($type) {
            MatchEventType::YellowCard->value => '<span title="Kartu kuning">' . $card('#FACC15', '#A16207') . '</span>',
            MatchEventType::RedCard->value, MatchEventType::SecondYellowRed->value => '<span title="Kartu merah">' . $card('#DC2626', '#7F1D1D') . '</span>',
            default => '<span title="Gol"><svg viewBox="0 0 15 15" width="20" height="20" aria-hidden="true"><circle cx="7.5" cy="7.5" r="7.2" fill="#fff"/><g fill="#0f172a" fill-opacity=".92"><polygon points="7.5 5 9.878 6.727 8.969 9.523 6.031 9.523 5.122 6.727"/><path d="M9.683,0.343 L8.969,2.522 L6.031,2.522 L5.317,0.343 A7.5,7.5 0 0 1 9.683,0.343 Z"/><path d="M1.731,12.285 L3.5,11 L5.877,12.727 L5.312,14.467 A7.5,7.5 0 0 1 1.731,12.285 Z"/><path d="M13.3,12.307 L11.5,11 L9.122,12.727 L9.75,14.639 A7.5,7.5 0 0 0 13.3,12.307 Z"/><path d="M9.683,0.343 L8.969,2.522 L6.031,2.522 L5.317,0.343 A7.5,7.5 0 0 1 9.683,0.343 Z" transform="rotate(-80 7.5 7.5)"/><path d="M9.683,0.343 L8.969,2.522 L6.031,2.522 L5.317,0.343 A7.5,7.5 0 0 1 9.683,0.343 Z" transform="rotate(80 7.5 7.5)"/></g><circle cx="7.5" cy="7.5" r="7.2" fill="none" stroke="#0f172a" stroke-width=".5"/></svg></span>',
        };
    }

    public static function penaltiesApplicable(CompetitionMatch $record, Get $get, string $repeaterKey = 'goals'): bool
    {
        $recorded = self::recordedScore($record, $get, $repeaterKey);

        return $recorded['home'] === $recorded['away'];
    }

    public static function penaltiesHint(CompetitionMatch $record, Get $get, string $repeaterKey = 'goals'): string
    {
        $recorded = self::recordedScore($record, $get, $repeaterKey);

        if ($record->competition_bracket_tie_id !== null && $recorded['home'] === $recorded['away'] && ! $get('penalties_played')) {
            return 'Skor seri di babak gugur belum menentukan pemenang. Aktifkan adu penalti lalu isi skor penaltinya (kecuali leg pertama pada pertandingan dua leg).';
        }

        return 'Aktifkan hanya jika pertandingan ditentukan lewat adu penalti. Skor penalti tidak boleh sama.';
    }

    /**
     * Isian pencetak gol yang belum tercatat; hasilnya masuk ke kronologi pertandingan.
     */
    public static function goalsRepeater(CompetitionMatch $record): Repeater
    {
        return Repeater::make('goals')
            ->label('Pencetak gol yang belum tercatat')
            ->helperText(function () use ($record): string {
                $score = app(MatchEventScoreProjection::class)->forMatch($record);

                return 'Gol yang sudah tercatat di kronologi: ' . $score['home_goals'] . ' – ' . $score['away_goals']
                    . '. Tambahkan hanya gol yang belum tercatat, lengkap dengan pencetak dan menitnya, agar muncul di kronologi pertandingan.';
            })
            ->visible(fn (): bool => auth('lts')->user()?->hasPermission('match-events.manage') === true)
            ->defaultItems(0)
            ->addActionLabel('Tambah gol')
            ->reorderable(false)
            ->live()
            ->columns(2)
            ->columnSpanFull()
            ->schema([
                Select::make('type')
                    ->label('Jenis gol')
                    ->options([
                        MatchEventType::Goal->value => 'Gol',
                        MatchEventType::OwnGoal->value => 'Gol bunuh diri',
                    ])
                    ->default(MatchEventType::Goal->value)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('competition_roster_id', null);
                    }),
                Select::make('competition_entry_id')
                    ->label(fn (Get $get): string => $get('type') === MatchEventType::OwnGoal->value ? 'Tim yang mendapat gol' : 'Tim pencetak gol')
                    ->options([
                        (string) $record->home_entry_id => $record->homeEntry?->participantLabel() ?? 'Tim kandang',
                        (string) $record->away_entry_id => $record->awayEntry?->participantLabel() ?? 'Tim tandang',
                    ])
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('competition_roster_id', null);
                    })
                    ->validationMessages(['required' => 'Pilih tim pencetak gol.']),
                Select::make('competition_roster_id')
                    ->label(fn (Get $get): string => $get('type') === MatchEventType::OwnGoal->value ? 'Pemain pencetak gol bunuh diri' : 'Pencetak gol')
                    ->searchable()
                    ->required()
                    ->disabled(fn (Get $get): bool => blank($get('competition_entry_id')))
                    ->placeholder(fn (Get $get): string => blank($get('competition_entry_id')) ? 'Pilih tim terlebih dahulu' : 'Pilih pemain dari roster')
                    ->options(fn (Get $get): array => self::scorerOptions($record, self::scorerEntryId($record, $get('type'), $get('competition_entry_id')), '', 50))
                    ->getSearchResultsUsing(fn (Get $get, string $search): array => self::scorerOptions($record, self::scorerEntryId($record, $get('type'), $get('competition_entry_id')), $search, 50))
                    ->getOptionLabelUsing(fn (Get $get, mixed $value): ?string => self::scorerLabel($record, self::scorerEntryId($record, $get('type'), $get('competition_entry_id')), $value))
                    ->validationMessages(['required' => 'Pilih pemain pencetak gol.']),
                Select::make('period')
                    ->label('Babak')
                    ->options([
                        'regular_time' => 'Waktu normal (1–90 menit)',
                        'extra_time_first' => 'Perpanjangan 1 (15 menit)',
                        'extra_time_second' => 'Perpanjangan 2 (15 menit)',
                    ])
                    ->default('regular_time')
                    ->required(),
                TextInput::make('minute')
                    ->label('Menit')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(90)
                    ->required()
                    ->validationMessages([
                        'required' => 'Menit gol wajib diisi.',
                        'numeric' => 'Menit gol harus berupa angka.',
                        'min' => 'Menit gol minimal 1.',
                        'max' => 'Menit gol maksimal 90 (pada babak perpanjangan, isi 1–15).',
                    ]),
                TextInput::make('stoppage_minute')
                    ->label('Tambahan menit (opsional)')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(10),
            ]);
    }

    /**
     * Mencatat gol dari form hasil ke kronologi, lalu menurunkan skor akhir dari seluruh gol tercatat.
     * Dipanggil di dalam transaksi yang sama dengan penyimpanan hasil.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> Data form ditambah home_score dan away_score hasil turunan.
     */
    public static function recordGoalsAndDeriveScore(CompetitionMatch $match, array $data, LtsUser $actor): array
    {
        $goals = array_values(array_filter((array) ($data['goals'] ?? [])));

        if ($goals !== []) {
            self::recordGoals($match, $goals, $data, $actor);
        }

        $recorded = app(MatchEventScoreProjection::class)->forMatch($match->fresh());

        return [...$data, 'home_score' => $recorded['home_goals'], 'away_score' => $recorded['away_goals']];
    }

    /**
     * @param  list<array<string, mixed>>  $goals
     * @param  array<string, mixed>  $data
     */
    private static function recordGoals(CompetitionMatch $match, array $goals, array $data, LtsUser $actor): void
    {
        $extraTimePlayed = filter_var($data['extra_time_played'] ?? false, FILTER_VALIDATE_BOOL);
        $payloads = [];

        foreach ($goals as $goal) {
            [$minuteOffset, $periodLength, $requiresExtraTime] = match ($goal['period'] ?? 'regular_time') {
                'regular_time' => [0, 90, false],
                'extra_time_first' => [90, 15, true],
                'extra_time_second' => [105, 15, true],
                default => throw ValidationException::withMessages(['goals' => 'Babak gol yang dipilih tidak valid.']),
            };
            $minute = (int) ($goal['minute'] ?? 0);

            if ($requiresExtraTime && ! $extraTimePlayed) {
                throw ValidationException::withMessages(['goals' => 'Gol pada babak perpanjangan memerlukan toggle "Ada perpanjangan waktu" diaktifkan.']);
            }

            if ($minute < 1 || $minute > $periodLength) {
                throw ValidationException::withMessages(['goals' => "Menit gol pada babak yang dipilih harus antara 1 dan {$periodLength}."]);
            }

            $type = $goal['type'] ?? null;
            $payloads[] = [
                'type' => $type instanceof BackedEnum ? (string) $type->value : (string) $type,
                'competition_entry_id' => (string) ($goal['competition_entry_id'] ?? ''),
                'primary_competition_roster_id' => filled($goal['competition_roster_id'] ?? null) ? (string) $goal['competition_roster_id'] : null,
                'secondary_competition_roster_id' => null,
                'minute' => $minute + $minuteOffset,
                'stoppage_minute' => filled($goal['stoppage_minute'] ?? null) ? (int) $goal['stoppage_minute'] : null,
                'notes' => null,
            ];
        }

        try {
            app(MatchEventService::class)->createGoalsForResult($match, $payloads, $actor);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['goals' => (string) collect($exception->errors())->flatten()->first()]);
        }
    }

    private static function scorerEntryId(CompetitionMatch $match, mixed $type, mixed $entryId): ?string
    {
        if (! is_string($entryId) || $entryId === '') {
            return null;
        }

        if ($type !== MatchEventType::OwnGoal->value) {
            return $entryId;
        }

        return match ($entryId) {
            (string) $match->home_entry_id => (string) $match->away_entry_id,
            (string) $match->away_entry_id => (string) $match->home_entry_id,
            default => null,
        };
    }

    /** @return array<string, string> */
    private static function scorerOptions(CompetitionMatch $match, ?string $entryId, string $search, int $limit): array
    {
        if ($entryId === null || ! in_array($entryId, [(string) $match->home_entry_id, (string) $match->away_entry_id], true)) {
            return [];
        }

        return CompetitionRoster::query()
            ->verified()
            ->where('competition_entry_id', $entryId)
            ->when(filled($search), fn ($query) => $query->whereHas('student', fn ($studentQuery) => $studentQuery
                ->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower(addcslashes($search, '%_\\')) . '%'])))
            ->with(self::scorerRelations($match))
            ->orderBy('jersey_number')
            ->limit($limit)
            ->get()
            ->mapWithKeys(fn (CompetitionRoster $roster): array => [$roster->getKey() => self::scorerName($roster)])
            ->all();
    }

    private static function scorerLabel(CompetitionMatch $match, ?string $entryId, mixed $rosterId): ?string
    {
        if ($entryId === null || ! is_string($rosterId)) {
            return null;
        }

        $roster = CompetitionRoster::query()->verified()->whereKey($rosterId)
            ->where('competition_entry_id', $entryId)->with(self::scorerRelations($match))->first();

        return $roster === null ? null : self::scorerName($roster);
    }

    /** @return array<int|string, mixed> */
    private static function scorerRelations(CompetitionMatch $match): array
    {
        return [
            'student',
            'matchLineups' => fn ($query) => $query->where('competition_match_id', $match->getKey()),
        ];
    }

    private static function scorerName(CompetitionRoster $roster): string
    {
        $lineup = $roster->matchLineups->first();

        return $roster->studentName()
            . ($roster->jersey_number ? ' (#' . $roster->jersey_number . ')' : '')
            . ($lineup !== null ? ' · ' . $lineup->role->getLabel() : '');
    }
}
