<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages;

use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchResultDecisionMethod;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\CompetitionMatch;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\CompetitionMatchService;
use App\Services\MatchResultService;
use App\Support\MatchResultFormSupport;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ViewCompetitionMatchOperations extends ViewRecord
{
    protected static string $resource = CompetitionMatchResource::class;

    protected function refreshMatchRecord(): void
    {
        $this->record->refresh();
        $this->record->unsetRelations();
        $this->refreshFormData([]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('scheduleMatch')
                ->label('Atur jadwal pertandingan')
                ->color('success')
                ->icon('heroicon-o-calendar-days')
                ->schema([
                    DateTimePicker::make('kickoff_at')->label('Tanggal dan waktu mulai (WIB)')->seconds(false)->required()->timezone(TenantTimezone::DEFAULT)->helperText('Waktu dalam WIB.'),
                    Select::make('venue_id')->label('Venue')->options(fn (): array => Venue::query()->where('is_active', true)->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->searchable()->nullable(),
                    TextInput::make('matchday')->label('Pekan (opsional)')->numeric()->integer()->minValue(1)->nullable()
                        ->disabled(fn (CompetitionMatch $record): bool => $record->hasFixedMatchday())
                        ->helperText(fn (CompetitionMatch $record): ?string => $record->hasFixedMatchday() ? 'Mengikuti jadwal yang sudah dibuat.' : null),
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
                    try {
                        $venue = filled($data['venue_id'] ?? null) ? Venue::query()->findOrFail($data['venue_id']) : null;
                        $matchday = $record->hasFixedMatchday() ? $record->matchday : (isset($data['matchday']) ? (int) $data['matchday'] : null);
                        $service->schedule($record, $data['kickoff_at'], $venue, $matchday, $this->ltsActor());
                    } catch (ValidationException $exception) {
                        MatchResultFormSupport::throwWithNotification($exception, 'Gagal menjadwalkan pertandingan');
                    }

                    $this->refreshMatchRecord();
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
                    try {
                        $service->start($record, $this->ltsActor());
                    } catch (ValidationException $exception) {
                        MatchResultFormSupport::throwWithNotification($exception, 'Pertandingan belum bisa dimulai');
                    }

                    $this->refreshMatchRecord();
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
                    try {
                        $service->end($record, $this->ltsActor());
                    } catch (ValidationException $exception) {
                        MatchResultFormSupport::throwWithNotification($exception, 'Pertandingan belum bisa diakhiri');
                    }

                    $this->refreshMatchRecord();
                    Notification::make()->title('Pertandingan menunggu hasil resmi')->success()->send();
                }),
            Action::make('saveResultDraft')
                ->label('Simpan Draf Hasil')
                ->color('gray')
                ->modalHeading('Simpan draf hasil pertandingan')
                ->modalSubmitActionLabel('Simpan Draf')
                ->modalCancelActionLabel('Batal')
                ->schema(fn (CompetitionMatch $record): array => self::resultSchema($record))
                ->fillForm(fn (CompetitionMatch $record): array => self::resultDefaults($record))
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::AwaitingResult
                    && auth('lts')->user()?->hasPermission('results.manage') === true)
                ->action(function (CompetitionMatch $record, array $data, MatchResultService $service): void {
                    try {
                        DB::transaction(function () use ($record, $data, $service): void {
                            $actor = $this->ltsActor();
                            $resultData = MatchResultFormSupport::recordGoalsAndDeriveScore($record, $data, $actor);
                            $service->saveDraft($record->fresh(), $resultData, $actor);
                        });
                    } catch (ValidationException $exception) {
                        MatchResultFormSupport::throwWithNotification($exception, 'Gagal menyimpan draf hasil');
                    }

                    $this->refreshMatchRecord();
                    Notification::make()->title('Draf hasil disimpan')->success()->send();
                }),
            Action::make('confirmResult')
                ->label('Konfirmasi Hasil')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Konfirmasi hasil resmi')
                ->modalDescription('Skor dihitung otomatis dari kronologi gol dan akan menjadi hasil resmi yang mengisi slot pemenang/kalah pada bagan. Lengkapi kronologi (gol, kartu, pergantian pemain) yang belum tercatat dan isi adu penalti jika seri di babak gugur.')
                ->modalSubmitActionLabel('Konfirmasi Hasil')
                ->modalCancelActionLabel('Batal')
                ->schema(fn (CompetitionMatch $record): array => self::resultSchema($record))
                ->fillForm(fn (CompetitionMatch $record): array => self::resultDefaults($record))
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::AwaitingResult
                    && auth('lts')->user()?->hasPermission('results.manage') === true)
                ->action(function (CompetitionMatch $record, array $data, MatchResultService $service): void {
                    try {
                        DB::transaction(function () use ($record, $data, $service): void {
                            $actor = $this->ltsActor();
                            $resultData = MatchResultFormSupport::recordGoalsAndDeriveScore($record, $data, $actor);
                            $draft = $service->saveDraft($record->fresh(), $resultData, $actor);
                            $service->confirm($draft, $actor);
                        });
                    } catch (ValidationException $exception) {
                        MatchResultFormSupport::throwWithNotification($exception, 'Gagal mengonfirmasi hasil resmi');
                    }

                    $this->refreshMatchRecord();
                    Notification::make()->title('Hasil resmi dikonfirmasi')->success()->send();
                }),
            Action::make('reopenResult')
                ->label('Buka Kembali Hasil')
                ->color('warning')
                ->schema([
                    Textarea::make('reason')->label('Alasan koreksi')->required()->minLength(3)->rows(3)
                        ->validationMessages([
                            'required' => 'Alasan koreksi wajib diisi.',
                            'min' => 'Alasan koreksi minimal 3 karakter.',
                        ]),
                ])
                ->requiresConfirmation()
                ->modalHeading('Buka kembali hasil resmi')
                ->modalDescription('Hasil akan kembali menjadi draf. Slot bagan yang aman akan dikosongkan; pertandingan turunan yang sudah memiliki operasi akan menghalangi koreksi.')
                ->modalSubmitActionLabel('Buka Kembali')
                ->modalCancelActionLabel('Batal')
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Completed
                    && auth('lts')->user()?->hasPermission('results.manage') === true)
                ->action(function (CompetitionMatch $record, array $data, MatchResultService $service): void {
                    try {
                        $service->reopen($record->result()->firstOrFail(), $data['reason'], $this->ltsActor());
                    } catch (ValidationException $exception) {
                        MatchResultFormSupport::throwWithNotification($exception, 'Gagal membuka kembali hasil');
                    }

                    $this->refreshMatchRecord();
                    Notification::make()->title('Hasil dibuka kembali untuk koreksi')->warning()->send();
                }),
        ];
    }

    /** @return list<DateTimePicker|FileUpload|Repeater|TextInput|Textarea|Toggle> */
    private static function resultSchema(CompetitionMatch $record): array
    {
        return [
            DateTimePicker::make('actual_started_at')
                ->label('Waktu mulai pertandingan (WIB)')
                ->timezone(TenantTimezone::DEFAULT)
                ->seconds(false)
                ->required()
                ->validationMessages([
                    'required' => 'Waktu mulai pertandingan wajib diisi.',
                ]),
            DateTimePicker::make('actual_ended_at')
                ->label('Waktu selesai pertandingan (WIB)')
                ->timezone(TenantTimezone::DEFAULT)
                ->seconds(false)
                ->required()
                ->rules(['after_or_equal:actual_started_at'])
                ->validationMessages([
                    'required' => 'Waktu selesai pertandingan wajib diisi.',
                    'after_or_equal' => 'Waktu selesai pertandingan harus sama atau setelah waktu mulai.',
                ]),
            MatchResultFormSupport::scorePreview($record),
            Toggle::make('extra_time_played')
                ->label('Ada perpanjangan waktu')
                ->default(false)
                ->live(),
            MatchResultFormSupport::goalsRepeater($record),
            Toggle::make('penalties_played')
                ->label('Ada adu penalti')
                ->default(false)
                ->live()
                ->visible(fn (Get $get): bool => MatchResultFormSupport::penaltiesApplicable($record, $get))
                ->helperText(fn (Get $get): string => MatchResultFormSupport::penaltiesHint($record, $get))
                ->afterStateUpdated(function (Get $get, Set $set): void {
                    if (! $get('penalties_played')) {
                        $set('home_penalty_score', null);
                        $set('away_penalty_score', null);
                    }
                }),
            TextInput::make('home_penalty_score')
                ->label('Skor penalti kandang')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->required(fn (Get $get): bool => (bool) $get('penalties_played'))
                ->visible(fn (Get $get): bool => (bool) $get('penalties_played') && MatchResultFormSupport::penaltiesApplicable($record, $get))
                ->validationMessages([
                    'required' => 'Skor penalti kandang wajib diisi saat adu penalti aktif.',
                    'numeric' => 'Skor penalti kandang harus berupa angka.',
                    'integer' => 'Skor penalti kandang harus berupa bilangan bulat.',
                    'min' => 'Skor penalti kandang minimal 0.',
                ]),
            TextInput::make('away_penalty_score')
                ->label('Skor penalti tandang')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->different('home_penalty_score')
                ->required(fn (Get $get): bool => (bool) $get('penalties_played'))
                ->visible(fn (Get $get): bool => (bool) $get('penalties_played') && MatchResultFormSupport::penaltiesApplicable($record, $get))
                ->validationMessages([
                    'required' => 'Skor penalti tandang wajib diisi saat adu penalti aktif.',
                    'numeric' => 'Skor penalti tandang harus berupa angka.',
                    'integer' => 'Skor penalti tandang harus berupa bilangan bulat.',
                    'min' => 'Skor penalti tandang minimal 0.',
                    'different' => 'Skor penalti tandang tidak boleh sama dengan skor penalti kandang.',
                ]),
            MatchResultFormSupport::evidenceUpload()
                ->label('Bukti foto skor')
                ->helperText('Opsional. Format JPG, PNG, atau WebP maksimal 10 MB.')
                ->columnSpanFull(),
            Textarea::make('notes')->label('Catatan hasil')->rows(2),
        ];
    }

    /** @return array<string, mixed> */
    private static function resultDefaults(CompetitionMatch $record): array
    {
        $result = $record->result;

        return [
            'actual_started_at' => $record->actual_started_at?->format('Y-m-d H:i:s'),
            'actual_ended_at' => $record->actual_ended_at?->format('Y-m-d H:i:s'),
            'extra_time_played' => $result?->extra_time_played ?? false,
            'penalties_played' => $result?->decision_method === MatchResultDecisionMethod::Penalties,
            'home_penalty_score' => $result?->home_penalty_score,
            'away_penalty_score' => $result?->away_penalty_score,
            'evidence_path' => $result?->evidence_path,
            'notes' => $result?->notes,
        ];
    }

    private function ltsActor(): LtsUser
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser, 403);

        return $actor;
    }
}
