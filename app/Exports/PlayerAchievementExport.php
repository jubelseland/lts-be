<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Models\PlayerAchievement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

/** @implements FromCollection<int, array<int, mixed>> */
final class PlayerAchievementExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    /** @param Builder<PlayerAchievement> $query */
    public function __construct(private readonly Builder $query) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->with(['student', 'squad.ageClass', 'achievementType'])
            ->orderByDesc('player_achievements.achievement_date')
            ->orderBy('player_achievements.title')
            ->get()
            ->map(fn (PlayerAchievement $achievement): array => $this->mapAchievement($achievement));
    }

    public function headings(): array
    {
        return ['Penerima', 'Tim', 'Siswa', 'Jenis prestasi', 'Judul', 'Tingkat', 'Penyelenggara', 'Lokasi', 'Tanggal', 'Peringkat', 'Catatan', 'Sertifikat'];
    }

    /** @return array<int, mixed> */
    private function mapAchievement(PlayerAchievement $achievement): array
    {
        $squadName = $achievement->squad?->name;
        $ageClassName = $achievement->squad?->ageClass?->name;

        return [
            $achievement->type === PlayerAchievement::TYPE_TEAM ? 'Tim' : 'Individu',
            $squadName === null ? null : $squadName . ($ageClassName ? ' — ' . $ageClassName : ''),
            $achievement->type === PlayerAchievement::TYPE_TEAM
                ? 'Dikirim ke siswa yang tergabung di tim'
                : data_get($achievement->student, 'name'),
            data_get($achievement->achievementType, 'name'),
            $achievement->title,
            $achievement->level,
            $achievement->organizer,
            $achievement->location,
            $achievement->getAttribute('achievement_date')?->format('Y-m-d'),
            $achievement->rank,
            $achievement->notes,
            filled($achievement->certificate_path) ? 'Ada' : 'Tidak ada',
        ];
    }
}
