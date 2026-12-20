<?php

namespace App\Services;

use App\Enums\TournamentTeamReadinessState;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Support\StudentAge;
use App\Support\TenantTimezone;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decides whether the players on a tournament team may be entered into a competition.
 *
 * The same rules back the team list, the player list and the registration itself, so what the
 * operator sees before registering is exactly what registering will enforce.
 */
class TournamentTeamReadiness
{
    /**
     * Why each player on the team cannot be entered, keyed by tournament roster id.
     *
     * @param  string|null  $squadReferenceDate  Date the squad membership must cover; defaults to today.
     * @return array<string, string>
     */
    public function issues(TournamentTeam $team, ?CarbonInterface $today = null, ?string $squadReferenceDate = null): array
    {
        $team->loadMissing(['rosters.student', 'squad']);
        $ageClass = $team->resolvedAgeClass();

        if ($ageClass === null) {
            return [];
        }

        if ($today === null) {
            $team->loadMissing('tenant.settings');
            $today = TenantTimezone::todayForTenant($team->tenant instanceof Tenant ? $team->tenant : null);
        }

        $referenceDate = $squadReferenceDate ?? $today->toDateString();
        $issues = [];

        foreach ($team->rosters as $roster) {
            $student = $roster->student;

            if ($student === null) {
                $issues[(string) $roster->getKey()] = 'Data siswa tidak ditemukan lagi. Keluarkan dari daftar pemain.';

                continue;
            }

            $issue = $this->issueFor($team, $student, $ageClass->age, $ageClass->name, $today, $referenceDate);

            if ($issue !== null) {
                $issues[(string) $roster->getKey()] = $issue;
            }
        }

        return $issues;
    }

    /**
     * @return array{state: TournamentTeamReadinessState, players: int, issues: array<string, string>}
     */
    public function summary(TournamentTeam $team, ?CarbonInterface $today = null): array
    {
        $team->loadMissing(['rosters', 'squad']);
        $players = $team->rosters->count();

        if ($team->resolvedAgeClass() === null) {
            return ['state' => TournamentTeamReadinessState::NoAgeClass, 'players' => $players, 'issues' => []];
        }

        if ($players === 0) {
            return ['state' => TournamentTeamReadinessState::Empty, 'players' => 0, 'issues' => []];
        }

        $issues = $this->issues($team, $today);

        return [
            'state' => $issues === [] ? TournamentTeamReadinessState::Ready : TournamentTeamReadinessState::NeedsFix,
            'players' => $players,
            'issues' => $issues,
        ];
    }

    private function issueFor(TournamentTeam $team, Student $student, int $teamAge, string $ageClassName, CarbonInterface $today, string $referenceDate): ?string
    {
        if ((string) $student->tenant_id !== (string) $team->tenant_id) {
            return 'bukan siswa SSB ini. Keluarkan dari daftar pemain.';
        }

        if ($student->registration_status !== 'accepted') {
            return "pendaftaran siswa belum diterima (status: {$student->registration_status}). Selesaikan penerimaan siswa atau keluarkan dari daftar pemain.";
        }

        if ($student->player_status !== 'active') {
            return "status pemain tidak aktif (status: {$student->player_status}). Aktifkan kembali atau keluarkan dari daftar pemain.";
        }

        if ($team->squad_id !== null) {
            $inSquad = $student->squadMemberships()->active()
                ->where('squad_id', $team->squad_id)
                ->whereDate('starts_at', '<=', $referenceDate)
                ->where(fn (Builder $query): Builder => $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $referenceDate))
                ->exists();

            if (! $inSquad) {
                $squadName = $team->squad?->name ?? 'tim ini';

                return "tidak lagi tergabung di skuad {$squadName} (mungkin sudah dipindah atau keanggotaannya berakhir). Masukkan kembali ke skuad tersebut, atau keluarkan dari daftar pemain.";
            }

            return null;
        }

        if (StudentAge::fromBirthDate($student->birth_date, $today) !== $teamAge) {
            return "usianya tidak sesuai kelompok usia tim ({$ageClassName}, {$teamAge} tahun). Perbaiki tanggal lahir atau keluarkan dari daftar pemain.";
        }

        return null;
    }
}
