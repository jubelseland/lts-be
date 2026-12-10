<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final readonly class CompetitionRosterEligibilityResult
{
    /** @param list<string> $failures */
    public function __construct(
        public bool $eligible,
        public array $failures,
        public CarbonImmutable $referenceDate,
    ) {}

    /** @return list<string> */
    public function failureMessages(): array
    {
        $messages = [
            'entry_not_approved' => 'Peserta kompetisi belum disetujui.',
            'competition_not_accepting_rosters' => 'Kompetisi tidak sedang dalam masa pendaftaran.',
            'student_inactive' => 'Siswa tidak aktif.',
            'category_inactive' => 'Kategori kompetisi tidak aktif.',
            'age_group_inactive' => 'Kelompok usia kompetisi tidak aktif.',
            'team_age_mismatch' => 'Usia tim SSB tidak sesuai dengan kelompok usia kompetisi.',
            'team_roster_missing' => 'Siswa tidak terdaftar pada roster Tim Kompetisi SSB ini.',
            'roster_size_limit_reached' => 'Batas jumlah siswa pada tim ini telah tercapai.',
        ];

        return array_map(fn (string $failure): string => $messages[$failure] ?? $failure, $this->failures);
    }
}
