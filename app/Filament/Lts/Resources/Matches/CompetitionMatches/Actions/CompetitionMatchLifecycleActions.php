<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Actions;

use App\Enums\CompetitionMatchStatus;
use App\Models\CompetitionMatch;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\CompetitionMatchService;
use App\Support\MatchResultFormSupport;
use App\Support\TenantTimezone;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class CompetitionMatchLifecycleActions
{
    public static function schedule(bool $iconOnly = true, ?Closure $afterSuccess = null): Action
    {
        return self::styled(
            Action::make('schedule')
                ->label('Jadwalkan')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('success')
                ->modalHeading('Jadwalkan pertandingan')
                ->modalDescription('Pertandingan akan berstatus Terjadwal dan tampil di jadwal kompetisi.')
                ->modalSubmitActionLabel('Jadwalkan')
                ->modalWidth('lg')
                ->schema(self::scheduleSchema())
                ->fillForm(self::scheduleDefaults(...))
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Draft && self::canManage())
                ->action(function (CompetitionMatch $record, array $data, CompetitionMatchService $service) use ($afterSuccess): void {
                    self::guard('Gagal menjadwalkan pertandingan', fn () => $service->schedule(
                        $record,
                        $data['kickoff_at'],
                        self::venue($data),
                        self::matchday($record, $data),
                        self::actor(),
                    ));
                    self::succeed('Pertandingan berhasil dijadwalkan', $afterSuccess);
                }),
            $iconOnly,
            'Jadwalkan pertandingan',
        );
    }

    public static function reschedule(bool $iconOnly = true, ?Closure $afterSuccess = null): Action
    {
        return self::styled(
            Action::make('reschedule')
                ->label('Atur ulang')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('warning')
                ->modalHeading('Atur ulang jadwal')
                ->modalSubmitActionLabel('Simpan jadwal baru')
                ->modalWidth('lg')
                ->schema(self::scheduleSchema())
                ->fillForm(self::scheduleDefaults(...))
                ->visible(fn (CompetitionMatch $record): bool => in_array($record->status, [CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Postponed], true) && self::canManage())
                ->action(function (CompetitionMatch $record, array $data, CompetitionMatchService $service) use ($afterSuccess): void {
                    self::guard('Gagal mengatur ulang jadwal', fn () => $service->reschedule(
                        $record,
                        $data['kickoff_at'],
                        self::venue($data),
                        self::matchday($record, $data),
                        self::actor(),
                    ));
                    self::succeed('Jadwal pertandingan diperbarui', $afterSuccess);
                }),
            $iconOnly,
            'Atur ulang jadwal',
        );
    }

    public static function postpone(bool $iconOnly = true, ?Closure $afterSuccess = null): Action
    {
        return self::styled(
            Action::make('postpone')
                ->label('Tunda')
                ->icon(Heroicon::OutlinedPauseCircle)
                ->color('warning')
                ->modalHeading('Tunda pertandingan')
                ->modalSubmitActionLabel('Tunda pertandingan')
                ->modalWidth('lg')
                ->schema([self::reasonField('Alasan penundaan')])
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Scheduled && self::canManage())
                ->action(function (CompetitionMatch $record, array $data, CompetitionMatchService $service) use ($afterSuccess): void {
                    self::guard('Gagal menunda pertandingan', fn () => $service->postpone($record, $data['status_reason'], self::actor()));
                    self::succeed('Pertandingan ditunda', $afterSuccess);
                }),
            $iconOnly,
            'Tunda pertandingan',
        );
    }

    public static function cancel(bool $iconOnly = true, ?Closure $afterSuccess = null): Action
    {
        return self::styled(
            Action::make('cancel')
                ->label('Batalkan')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->modalHeading('Batalkan pertandingan')
                ->modalDescription('Pembatalan tidak dapat dikembalikan ke draf.')
                ->modalSubmitActionLabel('Batalkan pertandingan')
                ->modalWidth('lg')
                ->schema([self::reasonField('Alasan pembatalan')])
                ->visible(fn (CompetitionMatch $record): bool => in_array($record->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Postponed], true) && self::canManage())
                ->action(function (CompetitionMatch $record, array $data, CompetitionMatchService $service) use ($afterSuccess): void {
                    self::guard('Gagal membatalkan pertandingan', fn () => $service->cancel($record, $data['status_reason'], self::actor()));
                    self::succeed('Pertandingan dibatalkan', $afterSuccess);
                }),
            $iconOnly,
            'Batalkan pertandingan',
        );
    }

    public static function deleteDraft(bool $iconOnly = true, ?Closure $afterSuccess = null): Action
    {
        return self::styled(
            Action::make('deleteDraft')
                ->label('Hapus draf')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Hapus draf pertandingan?')
                ->modalDescription('Draf yang dihapus tidak dapat dipulihkan.')
                ->modalSubmitActionLabel('Hapus draf')
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Draft && self::canManage())
                ->action(function (CompetitionMatch $record, CompetitionMatchService $service) use ($afterSuccess): void {
                    self::guard('Gagal menghapus draf', fn () => $service->deleteDraft($record, self::actor()));
                    self::succeed('Draf pertandingan dihapus', $afterSuccess);
                }),
            $iconOnly,
            'Hapus draf',
        );
    }

    /**
     * Satu form untuk memindahkan draf ke status berikutnya: Terjadwal (dengan jadwal) atau Dibatalkan (dengan alasan).
     */
    public static function changeStatus(?Closure $afterSuccess = null): Action
    {
        return Action::make('changeStatus')
            ->label('Ubah status')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->modalHeading('Ubah status pertandingan')
            ->modalDescription('Pilih status tujuan, lalu lengkapi data yang dibutuhkan.')
            ->modalSubmitActionLabel('Simpan status')
            ->modalWidth('lg')
            ->schema([
                Select::make('target_status')
                    ->label('Status tujuan')
                    ->options([
                        CompetitionMatchStatus::Scheduled->value => 'Terjadwal — tampil di jadwal kompetisi',
                        CompetitionMatchStatus::Cancelled->value => 'Dibatalkan — pertandingan tidak dimainkan',
                    ])
                    ->default(CompetitionMatchStatus::Scheduled->value)
                    ->native(false)
                    ->required()
                    ->live(),
                ...array_map(
                    fn ($field) => $field->visible(fn (Get $get): bool => $get('target_status') === CompetitionMatchStatus::Scheduled->value),
                    self::scheduleSchema(),
                ),
                self::reasonField('Alasan pembatalan')
                    ->visible(fn (Get $get): bool => $get('target_status') === CompetitionMatchStatus::Cancelled->value),
            ])
            ->fillForm(fn (CompetitionMatch $record): array => ['target_status' => CompetitionMatchStatus::Scheduled->value] + self::scheduleDefaults($record))
            ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Draft && self::canManage())
            ->action(function (CompetitionMatch $record, array $data, CompetitionMatchService $service) use ($afterSuccess): void {
                if (($data['target_status'] ?? null) === CompetitionMatchStatus::Cancelled->value) {
                    self::guard('Gagal membatalkan pertandingan', fn () => $service->cancel($record, $data['status_reason'], self::actor()));
                    self::succeed('Pertandingan dibatalkan', $afterSuccess);

                    return;
                }

                self::guard('Gagal menjadwalkan pertandingan', fn () => $service->schedule(
                    $record,
                    $data['kickoff_at'],
                    self::venue($data),
                    self::matchday($record, $data),
                    self::actor(),
                ));
                self::succeed('Pertandingan berhasil dijadwalkan', $afterSuccess);
            });
    }

    /** @return list<DateTimePicker|Select|TextInput> */
    public static function scheduleSchema(): array
    {
        return [
            DateTimePicker::make('kickoff_at')->label('Waktu mulai (WIB)')->seconds(false)->required()->native(false)->timezone(TenantTimezone::DEFAULT)->helperText('Waktu dalam WIB.'),
            Select::make('venue_id')->label('Venue')
                ->options(fn (): array => Venue::query()->where('is_active', true)->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->searchable()->nullable()->placeholder('Belum ditentukan'),
            TextInput::make('matchday')->label('Pekan')->numeric()->integer()->minValue(1)->nullable()
                ->disabled(fn (?CompetitionMatch $record): bool => $record?->hasFixedMatchday() === true)
                ->helperText(fn (?CompetitionMatch $record): ?string => $record?->hasFixedMatchday() === true ? 'Mengikuti jadwal yang sudah dibuat.' : null),
        ];
    }

    /** @return array{kickoff_at: ?string, venue_id: ?string, matchday: ?int} */
    private static function scheduleDefaults(CompetitionMatch $record): array
    {
        return [
            'kickoff_at' => $record->kickoff_at?->format('Y-m-d H:i:s'),
            'venue_id' => $record->venue_id,
            'matchday' => $record->matchday,
        ];
    }

    private static function reasonField(string $label): Textarea
    {
        return Textarea::make('status_reason')->label($label)->required()->minLength(3)->maxLength(5000)->rows(3);
    }

    private static function styled(Action $action, bool $iconOnly, string $tooltip): Action
    {
        return $iconOnly ? $action->iconButton()->tooltip($tooltip) : $action;
    }

    /** @param Closure(): mixed $callback */
    private static function guard(string $title, Closure $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            MatchResultFormSupport::throwWithNotification($exception, $title);
        }
    }

    private static function succeed(string $title, ?Closure $afterSuccess): void
    {
        Notification::make()->title($title)->success()->send();

        if ($afterSuccess !== null) {
            $afterSuccess();
        }
    }

    /** @param array<string, mixed> $data */
    private static function venue(array $data): ?Venue
    {
        return filled($data['venue_id'] ?? null) ? Venue::query()->whereKey($data['venue_id'])->firstOrFail() : null;
    }

    /** @param array<string, mixed> $data */
    private static function matchday(CompetitionMatch $record, array $data): ?int
    {
        if ($record->hasFixedMatchday()) {
            return $record->matchday;
        }

        return filled($data['matchday'] ?? null) ? (int) $data['matchday'] : null;
    }

    private static function canManage(): bool
    {
        return auth('lts')->user()?->hasPermission('matches.manage') ?? false;
    }

    private static function actor(): LtsUser
    {
        $user = auth('lts')->user();
        abort_unless($user instanceof LtsUser, 403);

        return $user;
    }
}
