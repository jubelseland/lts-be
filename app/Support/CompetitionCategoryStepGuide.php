<?php

namespace App\Support;

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Filament\Lts\Pages\CompetitionBracket;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Filament\Lts\Resources\Competitions\CompetitionResource;
use App\Models\CompetitionCategory;
use App\Services\CompetitionCategoryFinishService;

/**
 * Works out which steps an organiser has finished for an age group and where to go next.
 */
class CompetitionCategoryStepGuide
{
    public function __construct(private readonly CompetitionCategoryFinishService $finish) {}

    /** @return list<CompetitionCategoryGuideStep> */
    public function steps(CompetitionCategory $category): array
    {
        $definitions = match ($category->format()) {
            CompetitionCategoryFormat::Knockout => $this->knockoutSteps($category),
            CompetitionCategoryFormat::League => $this->leagueSteps($category),
            CompetitionCategoryFormat::LeaguePlayoff => $this->leaguePlayoffSteps($category),
            CompetitionCategoryFormat::GroupKnockout => $this->groupKnockoutSteps($category),
            null => [],
        };

        $steps = [];
        $currentAssigned = false;

        foreach ($definitions as [$step, $done]) {
            if ($done) {
                $steps[] = $step->withState('done');
            } elseif (! $currentAssigned) {
                $steps[] = $step->withState('current');
                $currentAssigned = true;
            } else {
                $steps[] = $step->withState('upcoming');
            }
        }

        return $steps;
    }

    public function current(CompetitionCategory $category): ?CompetitionCategoryGuideStep
    {
        foreach ($this->steps($category) as $step) {
            if ($step->state === 'current') {
                return $step;
            }
        }

        return null;
    }

    /** @return list<array{CompetitionCategoryGuideStep, bool}> */
    private function knockoutSteps(CompetitionCategory $category): array
    {
        $bracketUrl = CompetitionBracket::getUrl(['category' => $category->getKey()], panel: 'lts');
        $bracketStatus = $category->bracket()->value('status');
        $finished = $category->isFinished();

        return [
            [$this->approveTeamsStep($category), $this->teamsApproved($category)],
            [$this->step('create_bracket', 'Buat bagan (undian)', 'Sistem mengundi tim ke dalam bagan. Susunan masih bisa ditukar sebelum dikunci.', 'Buat bagan', $bracketUrl), $bracketStatus !== null],
            [$this->step('lock_bracket', 'Kunci bagan', 'Kunci bagan agar susunannya final dan diumumkan ke publik.', 'Buka bagan', $bracketUrl),
                $bracketStatus === CompetitionBracketStatus::Locked],
            [$this->step('start', 'Kompetisi berjalan', 'Kompetisi otomatis Berjalan setelah bagan semua kelompok usia dikunci.', 'Buka bagan', $bracketUrl),
                $this->hasStarted($category)],
            [$this->step('play_matches', 'Isi jadwal & hasil', 'Isi tanggal, lapangan, dan hasil setiap pertandingan sampai final dan perebutan juara 3.', 'Buka bagan', $bracketUrl), $finished],
            [$this->step('champion', 'Juara ditetapkan', 'Juara 1–3 tercatat otomatis setelah hasil final dan perebutan juara 3 disahkan.', null, null), $finished],
        ];
    }

    /** @return list<array{CompetitionCategoryGuideStep, bool}> */
    private function leagueSteps(CompetitionCategory $category): array
    {
        $leagueUrl = CompetitionLeague::getUrl(['category' => $category->getKey()], panel: 'lts');
        $hasMatches = $category->matches()->exists();

        return [
            [$this->approveTeamsStep($category), $this->teamsApproved($category)],
            [$this->step('create_schedule', 'Buat jadwal', 'Sistem membuat semua pertemuan antar tim secara otomatis.', 'Buat jadwal', $leagueUrl), $hasMatches],
            [$this->step('start', 'Mulai kompetisi', 'Setelah semua kelompok usia punya jadwal, tekan Lanjut ke Berjalan di card Status kompetisi.', 'Buka Grup & Jadwal', $leagueUrl), $this->hasStarted($category)],
            [$this->step('play_matches', 'Isi jadwal & hasil', 'Isi tanggal, lapangan, dan hasil setiap pertandingan.', 'Buka Grup & Jadwal', $leagueUrl),
                $category->isFinished() || ($hasMatches && $this->finish->pendingResultCount($category) === 0)],
            [$this->step('finish', 'Tutup liga & tetapkan juara', 'Juara 1–3 diambil dari klasemen akhir.', 'Tutup liga', $leagueUrl), $category->isFinished()],
        ];
    }

    /** @return list<array{CompetitionCategoryGuideStep, bool}> */
    private function leaguePlayoffSteps(CompetitionCategory $category): array
    {
        $leagueUrl = CompetitionLeague::getUrl(['category' => $category->getKey()], panel: 'lts');
        $bracketUrl = CompetitionBracket::getUrl(['category' => $category->getKey()], panel: 'lts');
        $hasLeagueMatches = $category->matches()->whereNull('competition_bracket_tie_id')->exists();
        $phaseClosed = $category->isFirstPhaseClosed();
        $bracketStatus = $category->bracket()->value('status');
        $finished = $category->isFinished();

        return [
            [$this->approveTeamsStep($category), $this->teamsApproved($category)],
            [$this->step('create_schedule', 'Buat jadwal liga', 'Sistem membuat semua pertemuan antar tim secara otomatis.', 'Buat jadwal', $leagueUrl), $hasLeagueMatches],
            [$this->step('start', 'Mulai kompetisi', 'Setelah semua kelompok usia punya jadwal, tekan Lanjut ke Berjalan di card Status kompetisi.', 'Buka Grup & Jadwal', $leagueUrl), $this->hasStarted($category)],
            [$this->step('play_league', 'Isi jadwal & hasil liga', 'Isi tanggal, lapangan, dan hasil setiap pertandingan liga.', 'Buka Grup & Jadwal', $leagueUrl),
                $phaseClosed || ($hasLeagueMatches && $this->finish->pendingResultCount($category) === 0)],
            [$this->step('close_phase', 'Tutup fase liga', 'Tim peringkat teratas lolos ke playoff dan bagan dibuat otomatis sebagai draf.', 'Tutup fase liga', $leagueUrl), $phaseClosed],
            [$this->step('lock_bracket', 'Cek & kunci bagan playoff', 'Periksa susunan bagan, tukar tim kalau perlu, lalu kunci agar tampil di halaman publik.', 'Buka bagan', $bracketUrl),
                $bracketStatus === CompetitionBracketStatus::Locked],
            [$this->step('play_playoff', 'Isi jadwal & hasil playoff', 'Isi tanggal, lapangan, dan hasil setiap pertandingan playoff sampai final dan perebutan juara 3.', 'Buka bagan', $bracketUrl), $finished],
            [$this->step('champion', 'Juara ditetapkan', 'Juara 1–3 tercatat otomatis setelah hasil final dan perebutan juara 3 disahkan.', null, null), $finished],
        ];
    }

    /** @return list<array{CompetitionCategoryGuideStep, bool}> */
    private function groupKnockoutSteps(CompetitionCategory $category): array
    {
        $leagueUrl = CompetitionLeague::getUrl(['category' => $category->getKey()], panel: 'lts');
        $bracketUrl = CompetitionBracket::getUrl(['category' => $category->getKey()], panel: 'lts');
        $hasGroups = $category->groups()->exists();
        $allPlaced = $hasGroups && ! $category->entries()->approved()->whereDoesntHave('groupAssignment')->exists();
        $hasGroupMatches = $category->matches()->whereNull('competition_bracket_tie_id')->exists();
        $phaseClosed = $category->isFirstPhaseClosed();
        $bracketStatus = $category->bracket()->value('status');
        $finished = $category->isFinished();

        return [
            [$this->approveTeamsStep($category), $this->teamsApproved($category)],
            [$this->step('create_groups', 'Buat grup', 'Bagi tim ke grup secara otomatis atau atur sendiri. Semua tim disetujui harus masuk grup.', 'Buka Grup & Jadwal', $leagueUrl), $allPlaced],
            [$this->step('create_schedule', 'Buat jadwal grup', 'Sistem membuat semua pertemuan antar tim di tiap grup secara otomatis.', 'Buat jadwal', $leagueUrl), $hasGroupMatches],
            [$this->step('start', 'Mulai kompetisi', 'Setelah semua kelompok usia punya jadwal, tekan Lanjut ke Berjalan di card Status kompetisi.', 'Buka Grup & Jadwal', $leagueUrl), $this->hasStarted($category)],
            [$this->step('play_groups', 'Isi jadwal & hasil grup', 'Isi tanggal, lapangan, dan hasil setiap pertandingan grup.', 'Buka Grup & Jadwal', $leagueUrl),
                $phaseClosed || ($hasGroupMatches && $this->finish->pendingResultCount($category) === 0)],
            [$this->step('close_phase', 'Tutup fase grup', 'Tim teratas tiap grup (dan peringkat terbaik) lolos ke knockout, bagan dibuat otomatis sebagai draf.', 'Tutup fase grup', $leagueUrl), $phaseClosed],
            [$this->step('lock_bracket', 'Cek & kunci bagan knockout', 'Periksa susunan bagan, tukar tim kalau perlu, lalu kunci agar tampil di halaman publik.', 'Buka bagan', $bracketUrl),
                $bracketStatus === CompetitionBracketStatus::Locked],
            [$this->step('play_knockout', 'Isi jadwal & hasil knockout', 'Isi tanggal, lapangan, dan hasil setiap pertandingan knockout sampai final dan perebutan juara 3.', 'Buka bagan', $bracketUrl), $finished],
            [$this->step('champion', 'Juara ditetapkan', 'Juara 1–3 tercatat otomatis setelah hasil final dan perebutan juara 3 disahkan.', null, null), $finished],
        ];
    }

    private function approveTeamsStep(CompetitionCategory $category): CompetitionCategoryGuideStep
    {
        return $this->step('approve_teams', 'Setujui tim', 'Minimal 2 tim disetujui dan tidak ada pendaftaran yang menunggu peninjauan.', 'Tinjau pendaftaran', $this->competitionUrl($category));
    }

    private function teamsApproved(CompetitionCategory $category): bool
    {
        return $category->entries()->approved()->count() >= 2
            && ! $category->entries()->whereIn('status', [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview])->exists();
    }

    private function hasStarted(CompetitionCategory $category): bool
    {
        return in_array($category->competition->status, [CompetitionStatus::Active, CompetitionStatus::Completed], true);
    }

    private function competitionUrl(CompetitionCategory $category): string
    {
        return CompetitionResource::getUrl('edit', ['record' => $category->competition_id], panel: 'lts');
    }

    private function step(string $key, string $label, string $description, ?string $actionLabel, ?string $url): CompetitionCategoryGuideStep
    {
        return new CompetitionCategoryGuideStep($key, $label, $description, 'upcoming', $actionLabel, $url);
    }
}
