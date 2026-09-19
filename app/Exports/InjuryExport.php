<?php

namespace App\Exports;

use App\Models\Injury;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class InjuryExport extends SafeExcelValueBinder implements FromCollection, ShouldAutoSize, WithHeadings
{
    public function __construct(private readonly Builder $query) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->with('student')
            ->get()
            ->map(fn (Injury $injury): array => [
                $injury->created_at?->format('Y-m-d'),
                $injury->student?->name,
                $injury->category,
                $injury->detail,
                StudentValueLabel::status($injury->status),
                $injury->review_note,
            ]);
    }

    public function headings(): array
    {
        return ['Tanggal laporan', 'Nama siswa', 'Kategori cedera', 'Keterangan', 'Status', 'Catatan keputusan'];
    }
}
