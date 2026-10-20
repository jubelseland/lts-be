<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Models\EmployeeLeaveRequest;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

/**
 * @implements FromCollection<int, array<int, mixed>>
 */
final class EmployeeLeaveExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    /** @param Builder<EmployeeLeaveRequest> $query */
    public function __construct(private readonly Builder $query) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->select([
                'id',
                'employee_id',
                'start_date',
                'end_date',
                'status',
                'reason',
                'reviewed_by',
                'reviewed_at',
                'review_notes',
                'leave_type',
            ])
            ->without(['employee.user.roles', 'employee.coachProfile'])
            ->with([
                'employee:id,employee_number,full_name',
                'reviewedBy:id,email',
            ])
            ->reorder()
            ->orderBy('start_date')
            ->orderBy('end_date')
            ->get()
            ->map(fn (EmployeeLeaveRequest $leave): array => $this->mapLeave($leave));
    }

    /** @return array<int, mixed> */
    private function mapLeave(EmployeeLeaveRequest $leave): array
    {
        return [
            $leave->employee?->getAttribute('full_name'),
            $leave->employee?->getAttribute('employee_number'),
            optional($leave->start_date)->format('Y-m-d'),
            optional($leave->end_date)->format('Y-m-d'),
            StudentValueLabel::status($leave->status),
            $leave->reason,
            $leave->reviewedBy?->getAttribute('email'),
            optional($leave->reviewed_at)->format('Y-m-d H:i:s'),
            $leave->review_notes,
            EmployeeLeaveRequest::typeLabel($leave->leave_type),
        ];
    }

    public function headings(): array
    {
        return ['Official atau pelatih', 'Nomor official', 'Tanggal mulai', 'Tanggal selesai', 'Status', 'Alasan', 'Direview oleh', 'Waktu review', 'Catatan review', 'Jenis izin'];
    }
}
