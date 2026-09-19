<?php

namespace App\Exports;

use App\Models\CoachAttendanceEntry;
use App\Models\EmployeeAttendanceEntry;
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

/** @implements FromCollection<int, array<int, mixed>> */
final class EmployeeAttendanceExport extends SafeExcelValueBinder implements FromCollection, ShouldAutoSize, WithHeadings
{
    public function __construct(
        private readonly User $actor,
        private readonly ?string $from = null,
        private readonly ?string $until = null,
    ) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        $employeeEntries = EmployeeAttendanceEntry::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->when($this->from, fn (Builder $query): Builder => $query->whereDate('attendance_date', '>=', $this->from))
            ->when($this->until, fn (Builder $query): Builder => $query->whereDate('attendance_date', '<=', $this->until))
            ->with('employee')
            ->get()
            ->map(fn (EmployeeAttendanceEntry $entry): array => $this->mapEmployeeEntry($entry));

        $coachEntries = CoachAttendanceEntry::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->when($this->from, fn (Builder $query): Builder => $query->whereHas('trainingSession', fn (Builder $sessionQuery): Builder => $sessionQuery->whereDate('session_date', '>=', $this->from)))
            ->when($this->until, fn (Builder $query): Builder => $query->whereHas('trainingSession', fn (Builder $sessionQuery): Builder => $sessionQuery->whereDate('session_date', '<=', $this->until)))
            ->with(['coachProfile.employee', 'trainingSession'])
            ->get()
            ->map(fn (CoachAttendanceEntry $entry): array => $this->mapCoachEntry($entry));

        return $this->sortRows($employeeEntries->concat($coachEntries));
    }

    public function headings(): array
    {
        return ['Jenis', 'Nama', 'Tanggal', 'Status', 'Check-in', 'Check-out', 'Jarak masuk (m)', 'Jarak keluar (m)', 'Catatan'];
    }

    /** @return array<int, mixed> */
    private function mapEmployeeEntry(EmployeeAttendanceEntry $entry): array
    {
        return [
            'Official',
            $entry->employee?->getAttribute('full_name'),
            $this->formatValue($entry->getAttribute('attendance_date'), 'Y-m-d'),
            StudentValueLabel::status($entry->getAttribute('status')),
            $this->formatTimestamp($entry->getAttribute('check_in_at'), 'Y-m-d H:i:s'),
            $this->formatTimestamp($entry->getAttribute('check_out_at'), 'Y-m-d H:i:s'),
            $entry->getAttribute('check_in_distance_meters'),
            $entry->getAttribute('check_out_distance_meters'),
            $entry->getAttribute('notes'),
        ];
    }

    /** @return array<int, mixed> */
    private function mapCoachEntry(CoachAttendanceEntry $entry): array
    {
        return [
            'Pelatih',
            data_get($entry->getRelation('coachProfile'), 'employee.full_name'),
            $this->formatValue($entry->trainingSession?->getAttribute('session_date'), 'Y-m-d'),
            StudentValueLabel::status($entry->getAttribute('status')),
            $this->formatTimestamp($entry->getAttribute('check_in_at'), 'Y-m-d H:i:s'),
            $this->formatTimestamp($entry->getAttribute('check_out_at'), 'Y-m-d H:i:s'),
            $entry->getAttribute('check_in_distance_meters'),
            $entry->getAttribute('check_out_distance_meters'),
            $entry->getAttribute('notes'),
        ];
    }

    private function formatValue(mixed $value, string $format): ?string
    {
        return match (true) {
            $value instanceof CarbonInterface => $value->format($format),
            $value === null => null,
            default => (string) $value,
        };
    }

    private function formatTimestamp(mixed $value, string $format): ?string
    {
        return $value instanceof CarbonInterface
            ? CarbonImmutable::instance($value)->setTimezone(TenantTimezone::forUser($this->actor))->format($format)
            : ($value === null ? null : (string) $value);
    }

    /**
     * @param  Collection<int, array<int, mixed>>  $rows
     * @return Collection<int, array<int, mixed>>
     */
    private function sortRows(Collection $rows): Collection
    {
        return $rows->sortByDesc(2)->values();
    }
}
