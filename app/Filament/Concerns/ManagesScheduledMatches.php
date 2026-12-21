<?php

namespace App\Filament\Concerns;

use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchLineupRole;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Actions\CompetitionMatchLifecycleActions;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\MatchLineup;
use App\Services\MatchLineupService;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Illuminate\Support\HtmlString;

/**
 * Tombol kartu pertandingan terjadwal: atur ulang jadwal (sama dengan Match Monitor) dan susunan pemain.
 */
trait ManagesScheduledMatches
{
    abstract protected function scheduledMatch(string $matchId): CompetitionMatch;

    public function rescheduleAction(): Action
    {
        return CompetitionMatchLifecycleActions::reschedule(iconOnly: false)
            ->record(fn (array $arguments): CompetitionMatch => $this->scheduledMatch((string) $arguments['matchId']))
            ->modalDescription(fn (CompetitionMatch $record): string => $record->homeEntry?->participantLabel() . ' vs ' . $record->awayEntry?->participantLabel());
    }

    public function canReschedule(CompetitionMatch $match): bool
    {
        return $match->status === CompetitionMatchStatus::Scheduled
            && auth('lts')->user()?->hasPermission('matches.manage') === true;
    }

    public function canArrangeLineup(CompetitionMatch $match): bool
    {
        return $match->status === CompetitionMatchStatus::Scheduled
            && auth('lts')->user()?->hasPermission('match-events.manage') === true;
    }

    /**
     * Peringatan di modal mulai pertandingan, hanya tampil selama susunan pemain belum siap.
     */
    private function lineupReminder(CompetitionMatch $match): Placeholder
    {
        $unreadyTeams = $this->unreadyLineups($match);

        return Placeholder::make('lineup_reminder')
            ->label('Susunan pemain belum siap')
            ->visible($unreadyTeams !== [])
            ->content(new HtmlString(implode('<br>', [
                ...array_map(e(...), $unreadyTeams),
                '<br>Jika pertandingan dimulai sekarang:',
                '• Susunan pemain terkunci dan tidak bisa dilengkapi lagi.',
                '• Pergantian pemain dan kartu kuning kedua hanya bisa dicatat untuk pemain yang ada di susunan.',
                '• Pemain di luar susunan tidak dihitung tampil di statistik, meski gol dan kartunya tetap bisa dicatat.',
                '• Jadwal tidak bisa diatur ulang atau ditunda lagi.',
            ])));
    }

    /** @return list<Action> */
    private function lineupFooterActions(CompetitionMatch $match): array
    {
        if (! $this->canArrangeLineup($match) || $this->unreadyLineups($match) === []) {
            return [];
        }

        return [
            Action::make('arrangeLineup')
                ->label('Atur susunan pemain')
                ->color('warning')
                ->url($this->matchOperationsUrl($match)),
        ];
    }

    /**
     * Tim dianggap siap bila pemain intinya sudah penuh, atau semua pemain terverifikasinya jika jumlahnya di bawah batas.
     *
     * @return list<string>
     */
    private function unreadyLineups(CompetitionMatch $match): array
    {
        $lineups = $match->loadMissing('lineups.roster')->lineups;
        $unready = [];

        foreach ([$match->homeEntry, $match->awayEntry] as $entry) {
            if (! $entry instanceof CompetitionEntry) {
                continue;
            }

            $teamLineups = $lineups->filter(fn (MatchLineup $lineup): bool => $lineup->roster?->competition_entry_id === $entry->getKey());
            $starters = $teamLineups->where('role', MatchLineupRole::Starter)->count();
            $verified = CompetitionRoster::query()->verified()->where('competition_entry_id', $entry->getKey())->count();
            $required = max(1, min(MatchLineupService::MAX_STARTERS, $verified));

            if ($starters < $required) {
                $unready[] = $entry->display_name . ': ' . ($teamLineups->isEmpty() ? 'belum diisi' : "{$starters} dari {$required} pemain inti");
            }
        }

        return $unready;
    }

    public function matchOperationsUrl(CompetitionMatch $match): string
    {
        return CompetitionMatchResource::getUrl('operations', ['record' => $match], panel: 'lts');
    }
}
