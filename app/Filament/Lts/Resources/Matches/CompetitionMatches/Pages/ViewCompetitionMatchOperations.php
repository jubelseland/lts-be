<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages;

use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchResultDecisionMethod;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\CompetitionMatch;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\CompetitionMatchService;
use App\Services\MatchEventScoreProjection;
use App\Services\MatchResultService;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class ViewCompetitionMatchOperations extends ViewRecord
{
    protected static string $resource = CompetitionMatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('scheduleMatch')
                ->label('Atur jadwal pertandingan')
                ->color('success')
                ->icon('heroicon-o-calendar-days')
                ->schema([
                    DateTimePicker::make('kickoff_at')->label('Tanggal dan waktu mulai')->seconds(false)->required(),
                    Select::make('venue_id')->label('Venue')->options(fn (): array => Venue::query()->where('is_active', true)->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->searchable()->nullable(),
                    TextInput::make('matchday')->label('Pekan (opsional)')->numeric()->integer()->minValue(1)->nullable(),
                ])
                ->fillForm(fn (CompetitionMatch $record): array => [
                    'kickoff_at' => $record->kickoff_at?->format('Y-m-d H:i:s'),
                    'venue_id' => $record->venue_id,
                    'matchday' => $record->matchday,
                ])
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Draft
                    && ($record->competition_bracket_tie_id === null || $record->bracketTie?->bracket?->status?->value === 'locked')
                    && auth('lts')->user()?->hasPermission('matches.manage') === true)
                ->action(function (CompetitionMatch $record, array $data, CompetitionMatchService $service): void {
                    $venue = filled($data['venue_id'] ?? null) ? Venue::query()->findOrFail($data['venue_id']) : null;
                    $service->schedule($record, $data['kickoff_at'], $venue, isset($data['matchday']) ? (int) $data['matchday'] : null, $this->ltsActor());
                    $this->refreshFormData(['status', 'kickoff_at', 'venue_id', 'matchday']);
                    Notification::make()->title('Pertandingan berhasil dijadwalkan')->success()->send();
                }),
            Action::make('startMatch')
                ->label('Mulai pertandingan')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('Status pertandingan akan berubah menjadi Live. Pastikan susunan pemain sudah benar.')
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Scheduled
                    && auth('lts')->user()?->hasPermission('match-events.manage') === true)
                ->action(function (CompetitionMatch $record, CompetitionMatchService $service): void {
                    $service->start($record, $this->ltsActor());
                    $this->refreshFormData(['status', 'actual_started_at', 'actual_ended_at']);
                    Notification::make()->title('Pertandingan dimulai')->success()->send();
                }),
            Action::make('endMatch')
                ->label('Akhiri pertandingan')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('Pencatatan peristiwa akan dikunci dan pertandingan menunggu verifikasi hasil resmi.')
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Live
                    && auth('lts')->user()?->hasPermission('match-events.manage') === true)
                ->action(function (CompetitionMatch $record, CompetitionMatchService $service): void {
                    $service->end($record, $this->ltsActor());
                    $this->refreshFormData(['status', 'actual_started_at', 'actual_ended_at']);
                    Notification::make()->title('Pertandingan menunggu hasil resmi')->success()->send();
                }),
            Action::make('saveResultDraft')
                ->label('Simpan Draf Hasil')
                ->color('gray')
                ->schema(fn (CompetitionMatch $record): array => self::resultSchema($record))
                ->fillForm(fn (CompetitionMatch $record, MatchEventScoreProjection $projection): array => self::resultDefaults($record, $projection))
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::AwaitingResult
                    && auth('lts')->user()?->hasPermission('results.manage') === true)
                ->action(function (CompetitionMatch $record, array $data, MatchResultService $service): void {
                    $service->saveDraft($record, $data, $this->ltsActor());
                    $this->refreshFormData(['status', 'result']);
                    Notification::make()->title('Draf hasil disimpan')->success()->send();
                }),
            Action::make('confirmResult')
                ->label('Konfirmasi Hasil')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Konfirmasi hasil resmi')
                ->modalDescription('Skor ini akan menjadi hasil resmi dan dapat mengisi slot pemenang/kalah pada bagan. Pastikan hasil dan alasan perbedaan sudah benar.')
                ->schema(fn (CompetitionMatch $record): array => self::resultSchema($record))
                ->fillForm(fn (CompetitionMatch $record, MatchEventScoreProjection $projection): array => self::resultDefaults($record, $projection))
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::AwaitingResult
                    && auth('lts')->user()?->hasPermission('results.manage') === true)
                ->action(function (CompetitionMatch $record, array $data, MatchResultService $service): void {
                    $draft = $service->saveDraft($record, $data, $this->ltsActor());
                    $service->confirm($draft, $this->ltsActor());
                    $this->refreshFormData(['status', 'result']);
                    Notification::make()->title('Hasil resmi dikonfirmasi')->success()->send();
                }),
            Action::make('reopenResult')
                ->label('Buka Kembali Hasil')
                ->color('warning')
                ->schema([
                    Textarea::make('reason')->label('Alasan koreksi')->required()->minLength(3)->rows(3),
                ])
                ->requiresConfirmation()
                ->modalHeading('Buka kembali hasil resmi')
                ->modalDescription('Hasil akan kembali menjadi draf. Slot bagan yang aman akan dikosongkan; pertandingan turunan yang sudah memiliki operasi akan menghalangi koreksi.')
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Completed
                    && auth('lts')->user()?->hasPermission('results.manage') === true)
                ->action(function (CompetitionMatch $record, array $data, MatchResultService $service): void {
                    $service->reopen($record->result()->firstOrFail(), $data['reason'], $this->ltsActor());
                    $this->refreshFormData(['status', 'result']);
                    Notification::make()->title('Hasil dibuka kembali untuk koreksi')->warning()->send();
                }),
        ];
    }

    /** @return list<DateTimePicker|FileUpload|TextInput|Textarea|Toggle> */
    private static function resultSchema(CompetitionMatch $record): array
    {
        return [
            DateTimePicker::make('actual_started_at')->label('Waktu mulai pertandingan')->seconds(false)->required(),
            DateTimePicker::make('actual_ended_at')->label('Waktu selesai pertandingan')->seconds(false)->required()
                ->rules(['after_or_equal:actual_started_at']),
            TextInput::make('home_score')->label('Skor kandang')->numeric()->integer()->minValue(0)->required(),
            TextInput::make('away_score')->label('Skor tandang')->numeric()->integer()->minValue(0)->required(),
            Toggle::make('extra_time_played')->label('Ada perpanjangan waktu')->default(false),
            Toggle::make('penalties_played')->label('Ada adu penalti')->default(false)->live()
                ->afterStateUpdated(function (Get $get, Set $set): void {
                    if (! $get('penalties_played')) {
                        $set('home_penalty_score', null);
                        $set('away_penalty_score', null);
                    }
                }),
            TextInput::make('home_penalty_score')->label('Skor penalti kandang')->numeric()->integer()->minValue(0)
                ->required(fn (Get $get): bool => (bool) $get('penalties_played'))
                ->visible(fn (Get $get): bool => (bool) $get('penalties_played')),
            TextInput::make('away_penalty_score')->label('Skor penalti tandang')->numeric()->integer()->minValue(0)
                ->required(fn (Get $get): bool => (bool) $get('penalties_played'))
                ->visible(fn (Get $get): bool => (bool) $get('penalties_played')),
            FileUpload::make('evidence_path')->label('Bukti foto skor')->image()
                ->disk('lts-private')->directory('competition-match-evidence')->visibility('private')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(10240)->columnSpanFull(),
            Textarea::make('discrepancy_reason')->label('Alasan perbedaan skor')
                ->helperText(fn (Get $get, CompetitionMatch $record): string => self::reconciliationHint($record, $get))
                ->rows(2),
            Textarea::make('notes')->label('Catatan hasil')->rows(2),
        ];
    }

    /** @return array<string, mixed> */
    private static function resultDefaults(CompetitionMatch $record, MatchEventScoreProjection $projection): array
    {
        $result = $record->result;
        $score = $projection->forMatch($record);

        return [
            'actual_started_at' => $record->actual_started_at?->format('Y-m-d H:i:s'),
            'actual_ended_at' => $record->actual_ended_at?->format('Y-m-d H:i:s'),
            'home_score' => $result->home_score ?? $score['home_goals'],
            'away_score' => $result->away_score ?? $score['away_goals'],
            'extra_time_played' => $result?->extra_time_played ?? false,
            'penalties_played' => $result?->decision_method === MatchResultDecisionMethod::Penalties,
            'home_penalty_score' => $result?->home_penalty_score,
            'away_penalty_score' => $result?->away_penalty_score,
            'evidence_path' => $result?->evidence_path,
            'discrepancy_reason' => $result?->discrepancy_reason,
            'notes' => $result?->notes,
        ];
    }

    private static function reconciliationHint(CompetitionMatch $record, Get $get): string
    {
        $score = app(MatchEventScoreProjection::class)->forMatch($record);
        $home = $get('home_score') ?? $score['home_goals'];
        $away = $get('away_score') ?? $score['away_goals'];

        return 'Skor sementara dari event: ' . $score['home_goals'] . ' – ' . $score['away_goals']
            . ' · Hasil resmi: ' . $home . ' – ' . $away
            . (($score['home_goals'] !== (int) $home || $score['away_goals'] !== (int) $away)
                ? '. Wajib jelaskan perbedaannya sebelum konfirmasi.'
                : '. Tidak ada perbedaan skor event.');
    }

    private function ltsActor(): LtsUser
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser, 403);

        return $actor;
    }
}
