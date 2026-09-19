<?php

namespace App\Exports;

use App\Models\StudentAttendanceEntry;
use App\Models\User;
use App\Support\StudentValueLabel;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class StudentAttendanceExport extends SafeExcelValueBinder implements FromCollection, ShouldAutoSize, WithHeadings
{
    public function __construct(
        private readonly Builder $query,
        private readonly User $actor,
    ) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->with(['trainingSession', 'student'])
            ->get()
            ->map(fn (StudentAttendanceEntry $entry): array => [
                $entry->trainingSession?->session_date?->format('Y-m-d'),
                $entry->student?->name,
                StudentValueLabel::status($entry->status),
                StudentValueLabel::source($entry->source),
                $this->formatTimestamp($entry->checked_at),
                $entry->notes,
            ]);
    }

    public function headings(): array
    {
        return ['Tanggal sesi', 'Nama siswa', 'Status', 'Sumber', 'Waktu dicatat', 'Catatan'];
    }

    private function formatTimestamp(?CarbonInterface $date): ?string
    {
        return $date === null
            ? null
            : CarbonImmutable::instance($date)->setTimezone(TenantTimezone::forUser($this->actor))->format('Y-m-d H:i:s');
    }
}
