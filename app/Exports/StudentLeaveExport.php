<?php

namespace App\Exports;

use App\Models\StudentLeaveRequest;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class StudentLeaveExport extends SafeExcelValueBinder implements FromCollection, ShouldAutoSize, WithHeadings
{
    public function __construct(private readonly Builder $query) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->with('student')
            ->get()
            ->map(fn (StudentLeaveRequest $leave): array => [
                $leave->student?->name,
                $leave->start_date?->format('Y-m-d'),
                $leave->end_date?->format('Y-m-d'),
                StudentValueLabel::status($leave->status),
                StudentValueLabel::source($leave->approval_source),
                $leave->reason,
            ]);
    }

    public function headings(): array
    {
        return ['Nama siswa', 'Mulai izin', 'Selesai izin', 'Status', 'Sumber persetujuan', 'Alasan'];
    }
}
