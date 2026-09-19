<?php

namespace App\Exports;

use App\Models\Squad;
use App\Models\StudentSquadMembership;
use App\Models\User;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

final class SquadStudentExport extends SafeExcelValueBinder implements FromCollection, ShouldAutoSize, WithHeadings, WithTitle
{
    public function __construct(
        private readonly User $actor,
        private readonly Squad $squad,
    ) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return StudentSquadMembership::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->where('squad_id', $this->squad->getKey())
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->with('student')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (StudentSquadMembership $membership): array => [
                $membership->student?->name,
                $membership->student?->nisn,
                $membership->student?->nik,
                $membership->student?->birth_date?->format('Y-m-d'),
                $membership->student?->birth_date?->age,
                $membership->starts_at?->format('Y-m-d'),
                $membership->notes,
            ]);
    }

    public function headings(): array
    {
        return ['Nama siswa', 'NISN', 'NIK', 'Tanggal lahir', 'Usia', 'Tanggal mulai', 'Catatan'];
    }

    public function title(): string
    {
        $title = str_replace(['\\', '/', '*', '?', ':', '[', ']'], '-', $this->squad->code ?: $this->squad->name);

        return mb_substr(trim($title) ?: 'Tim', 0, 31);
    }
}
