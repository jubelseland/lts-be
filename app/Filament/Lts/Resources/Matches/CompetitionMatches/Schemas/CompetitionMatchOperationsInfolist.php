<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Schemas;

use App\Enums\CompetitionMatchStatus;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\MatchResult;
use App\Services\MatchEventScoreProjection;
use App\Support\TenantTimezone;
use Carbon\CarbonInterface;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CompetitionMatchOperationsInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pertandingan')
                ->columns(3)
                ->schema([
                    TextEntry::make('category.competition.name')->label('Kompetisi'),
                    TextEntry::make('category.name')->label('Kelompok usia'),
                    TextEntry::make('match_number')->label('Nomor pertandingan'),
                    TextEntry::make('homeEntry.participant_label')->label('Kandang · Tim - SSB')->state(fn (CompetitionMatch $record): ?string => $record->homeEntry?->participantLabel())->placeholder('Peserta belum ditentukan'),
                    TextEntry::make('awayEntry.participant_label')->label('Tandang · Tim - SSB')->state(fn (CompetitionMatch $record): ?string => $record->awayEntry?->participantLabel())->placeholder('Peserta belum ditentukan'),
                    TextEntry::make('status')->label('Status')->badge(),
                    TextEntry::make('kickoff_at')->label('Jadwal (WIB)')->dateTime('d M Y H:i', TenantTimezone::DEFAULT)->placeholder('Belum dijadwalkan'),
                    TextEntry::make('actual_started_at')->label('Waktu mulai aktual (WIB)')->dateTime('d M Y H:i', TenantTimezone::DEFAULT)->placeholder('Belum dimulai'),
                    TextEntry::make('actual_ended_at')->label('Waktu selesai aktual (WIB)')->dateTime('d M Y H:i', TenantTimezone::DEFAULT)->placeholder('Belum selesai'),
                    TextEntry::make('provisional_score')
                        ->label('Skor sementara')
                        ->state(function (CompetitionMatch $record, MatchEventScoreProjection $projection): string {
                            $score = $projection->forMatch($record);

                            return $score['home_goals'] . ' – ' . $score['away_goals'] . ' · ' . $score['label'];
                        })
                        ->visible(fn (CompetitionMatch $record): bool => in_array($record->status->value, ['live', 'awaiting_result'], true)),
                    TextEntry::make('status_reason')->label('Catatan status')->placeholder('Tidak ada'),
                ]),
            Section::make('Hasil Resmi')
                ->description('Skor resmi dicatat terpisah dari skor sementara hasil pencatatan event.')
                ->columns(3)
                ->schema([
                    TextEntry::make('result_score')->label('Skor resmi')->state(fn (CompetitionMatch $record): string => self::officialScore($record->result))
                        ->weight('bold')->size('lg'),
                    TextEntry::make('result_decision')->label('Cara penentuan')->state(fn (CompetitionMatch $record): string => $record->result?->decision_method->getLabel() ?? 'Belum dikonfirmasi'),
                    TextEntry::make('result_confirmed_by')->label('Dikonfirmasi oleh')->state(fn (CompetitionMatch $record): string => $record->result?->confirmedBy->name ?? '—'),
                    TextEntry::make('result_confirmed_at')->label('Waktu konfirmasi (WIB)')->state(fn (CompetitionMatch $record): ?CarbonInterface => $record->result?->confirmed_at)
                        ->dateTime('d M Y H:i', TenantTimezone::DEFAULT)
                        ->placeholder('Belum dikonfirmasi'),
                    ImageEntry::make('result_evidence')
                        ->label('Foto bukti skor')
                        ->state(fn (CompetitionMatch $record): ?string => filled($record->result?->evidence_path) ? route('lts.match-results.evidence', $record->result) : null)
                        ->url(fn (?string $state): ?string => $state, shouldOpenInNewTab: true)
                        ->imageHeight(160)
                        ->extraImgAttributes(['alt' => 'Foto bukti skor', 'title' => 'Klik untuk melihat ukuran penuh'])
                        ->placeholder('Tidak ada foto')
                        ->columnSpanFull(),
                    TextEntry::make('result_projection')->label('Perbandingan event')->state(function (CompetitionMatch $record, MatchEventScoreProjection $projection): string {
                        $score = $projection->forMatch($record);
                        $official = $record->result;
                        if ($official === null) {
                            return 'Skor sementara dari event: ' . $score['home_goals'] . ' – ' . $score['away_goals'];
                        }

                        return 'Skor sementara dari event: ' . $score['home_goals'] . ' – ' . $score['away_goals']
                            . ' · Hasil resmi: ' . $official->home_score . ' – ' . $official->away_score;
                    })
                        ->color(function (CompetitionMatch $record, MatchEventScoreProjection $projection): string {
                            $score = $projection->forMatch($record);
                            $result = $record->result;

                            return $result !== null && ($score['home_goals'] !== $result->home_score || $score['away_goals'] !== $result->away_score)
                                ? 'warning'
                                : 'success';
                        })
                        ->columnSpanFull(),
                    TextEntry::make('result_discrepancy_reason')->label('Alasan perbedaan skor')
                        ->state(fn (CompetitionMatch $record): ?string => $record->result?->discrepancy_reason)
                        ->placeholder('Tidak ada perbedaan yang dicatat')->columnSpanFull(),
                    TextEntry::make('result_reopen_reason')->label('Alasan koreksi terakhir')
                        ->state(fn (CompetitionMatch $record): ?string => $record->result?->reopen_reason)
                        ->placeholder('Belum pernah dibuka kembali')->columnSpanFull(),
                    TextEntry::make('result_notes')->label('Catatan hasil')
                        ->state(fn (CompetitionMatch $record): ?string => $record->result?->notes)
                        ->placeholder('Tidak ada catatan')->columnSpanFull(),
                ])
                ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Completed),
            Section::make('Susunan Kandang')
                ->schema([
                    TextEntry::make('home_lineup')->label('Pemain')->state(fn (CompetitionMatch $record): array => self::lineupLines($record, 'home'))
                        ->listWithLineBreaks()->placeholder('Roster terverifikasi belum tersedia.'),
                ]),
            Section::make('Susunan Tandang')
                ->schema([
                    TextEntry::make('away_lineup')->label('Pemain')->state(fn (CompetitionMatch $record): array => self::lineupLines($record, 'away'))
                        ->listWithLineBreaks()->placeholder('Roster terverifikasi belum tersedia.'),
                ]),
        ]);
    }

    /** @return list<string> */
    private static function lineupLines(CompetitionMatch $match, string $side): array
    {
        $entry = $match->{"{$side}Entry"};
        if ($entry === null) {
            return ['Peserta belum ditentukan.'];
        }

        $rosters = CompetitionRoster::query()
            ->verified()
            ->where('competition_entry_id', $entry->getKey())
            ->with([
                'student',
                'matchLineups' => fn ($query) => $query->where('competition_match_id', $match->getKey()),
            ])
            ->orderBy('jersey_number')
            ->get();

        if ($rosters->isEmpty()) {
            return ['Roster terverifikasi belum tersedia.'];
        }

        $hasLineup = $rosters->contains(fn (CompetitionRoster $roster): bool => $roster->matchLineups->isNotEmpty());
        $lines = $rosters
            ->sortBy(fn (CompetitionRoster $roster): int => $roster->matchLineups->first()?->sort_order ?? PHP_INT_MAX)
            ->map(function (CompetitionRoster $roster): string {
                $lineup = $roster->matchLineups->first();

                return ($roster->jersey_number ? '#' . $roster->jersey_number . ' ' : '')
                    . $roster->studentName()
                    . ($lineup !== null ? ' · ' . $lineup->role->getLabel() . ($lineup->is_captain ? ' · Kapten' : '') : '');
            })
            ->values()
            ->all();

        return $hasLineup ? $lines : ['Susunan belum dibuat, menampilkan roster terverifikasi:', ...$lines];
    }

    private static function officialScore(?MatchResult $result): string
    {
        if ($result === null || ! $result->isOfficial()) {
            return 'Belum dikonfirmasi';
        }

        $score = $result->home_score . ' – ' . $result->away_score;
        if ($result->home_penalty_score !== null && $result->away_penalty_score !== null) {
            $score .= ' (' . $result->home_penalty_score . ' – ' . $result->away_penalty_score . ' adu penalti)';
        }

        return $score;
    }
}
