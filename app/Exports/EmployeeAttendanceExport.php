<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Filament\App\Resources\EmployeeAttendances\EmployeeAttendanceResource;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Models\CoachAttendanceEntry;
use App\Models\EmployeeAttendanceEntry;
use App\Models\Squad;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Support\StudentValueLabel;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

/** @implements FromCollection<int, array<int, mixed>> */
final class EmployeeAttendanceExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    public function __construct(
        private readonly User $actor,
        private readonly ?string $from = null,
        private readonly ?string $until = null,
        private readonly array $filters = [],
    ) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        $employeeEntries = EmployeeAttendanceEntry::query()
            ->select([
                'id',
                'tenant_id',
                'employee_id',
                'attendance_date',
                'status',
                'check_in_at',
                'check_out_at',
                'check_in_distance_meters',
                'check_out_distance_meters',
                'notes',
            ])
            ->where('tenant_id', $this->actor->tenant_id)
            ->when($this->from, fn (Builder $query): Builder => $query->whereDate('attendance_date', '>=', $this->from))
            ->when($this->until, fn (Builder $query): Builder => $query->whereDate('attendance_date', '<=', $this->until))
            ->when(data_get($this->filters, 'attendance_source.value') === 'coach', fn (Builder $query): Builder => $query->whereRaw('1 = 0'))
            ->when(data_get($this->filters, 'status.value'), fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when(data_get($this->filters, 'training_period_id.value'), fn (Builder $query, string $periodId): Builder => $this->applyEmployeePeriodFilter($query, $periodId))
            ->with('employee:id,full_name')
            ->tap(fn (Builder $query): Builder => $this->applyRoleFilter($query, 'employee.user.roles'))
            ->get()
            ->map(fn (EmployeeAttendanceEntry $entry): array => $this->mapEmployeeEntry($entry));

        $coachEntries = CoachAttendanceEntry::query()
            ->select([
                'id',
                'tenant_id',
                'training_session_id',
                'coach_profile_id',
                'status',
                'check_in_at',
                'check_out_at',
                'check_in_distance_meters',
                'check_out_distance_meters',
                'notes',
            ])
            ->where('tenant_id', $this->actor->tenant_id)
            ->when($this->from, fn (Builder $query): Builder => $query->whereHas('trainingSession', fn (Builder $sessionQuery): Builder => $sessionQuery->whereDate('session_date', '>=', $this->from)))
            ->when($this->until, fn (Builder $query): Builder => $query->whereHas('trainingSession', fn (Builder $sessionQuery): Builder => $sessionQuery->whereDate('session_date', '<=', $this->until)))
            ->when(data_get($this->filters, 'attendance_source.value') === 'employee', fn (Builder $query): Builder => $query->whereRaw('1 = 0'))
            ->when(data_get($this->filters, 'status.value'), fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when(data_get($this->filters, 'training_period_id.value'), fn (Builder $query, string $periodId): Builder => $this->applyCoachPeriodFilter($query, $periodId))
            ->tap(fn (Builder $query): Builder => $this->applyRoleFilter($query, 'coachProfile.employee.user.roles'))
            ->with([
                'coachProfile:id,employee_id',
                'coachProfile.employee:id,full_name',
                'coachProfile.squads:id,tenant_id,age_class_id,name,code',
                'coachProfile.squads.ageClass:id,tenant_id,name,age',
                'trainingSession:id,session_date',
            ])
            ->get()
            ->map(fn (CoachAttendanceEntry $entry): array => $this->mapCoachEntry($entry));

        return $this->sortRows($employeeEntries->concat($coachEntries));
    }

    public function headings(): array
    {
        return ['Jenis', 'Nama', 'Kode tim', 'Nama tim', 'Kelompok usia tim', 'Tanggal', 'Status', 'Check-in', 'Check-out', 'Jarak masuk (m)', 'Jarak keluar (m)', 'Catatan'];
    }

    /** @return array<int, mixed> */
    private function mapEmployeeEntry(EmployeeAttendanceEntry $entry): array
    {
        return [
            'Official',
            $entry->employee?->getAttribute('full_name'),
            null,
            null,
            null,
            $this->formatValue($entry->getAttribute('attendance_date'), 'Y-m-d'),
            self::statusLabel($entry->getAttribute('status')),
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
        $squads = $entry->coachProfile?->squads ?? collect();

        return [
            'Pelatih',
            data_get($entry->getRelation('coachProfile'), 'employee.full_name'),
            $squads->pluck('code')->filter()->implode(', '),
            $squads->pluck('name')->filter()->implode(', '),
            $squads
                ->map(fn (Squad $squad): string => SquadResource::ageClassLabel($squad->ageClass))
                ->unique()
                ->implode(', '),
            $this->formatValue($entry->trainingSession?->getAttribute('session_date'), 'Y-m-d'),
            self::statusLabel($entry->getAttribute('status')),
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

    private static function statusLabel(?string $status): ?string
    {
        return EmployeeAttendanceResource::statusOptions()[$status] ?? StudentValueLabel::status($status);
    }

    private function formatTimestamp(mixed $value, string $format): ?string
    {
        return $value instanceof CarbonInterface
            ? CarbonImmutable::instance($value)->setTimezone(TenantTimezone::forUser($this->actor))->format($format)
            : ($value === null ? null : (string) $value);
    }

    private function applyRoleFilter(Builder $query, string $relationship): Builder
    {
        $roleId = data_get($this->filters, 'employee_role.value');

        if (! is_string($roleId) || blank($roleId)) {
            return $query;
        }

        return $query->whereHas($relationship, fn (Builder $roleQuery): Builder => $roleQuery
            ->whereKey($roleId)
            ->where('roles.tenant_id', $this->actor->tenant_id)
            ->whereNotIn('roles.code', ['admin', 'siswa']));
    }

    private function applyEmployeePeriodFilter(Builder $query, string $periodId): Builder
    {
        $period = TrainingPeriod::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->find($periodId);

        if ($period === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereDate('attendance_date', '>=', $period->start_date->toDateString())
            ->whereDate('attendance_date', '<=', $period->end_date->toDateString());
    }

    private function applyCoachPeriodFilter(Builder $query, string $periodId): Builder
    {
        $period = TrainingPeriod::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->find($periodId);

        if ($period === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('trainingSession', fn (Builder $sessionQuery): Builder => $sessionQuery
            ->where('training_period_id', $period->getKey())
            ->whereDate('session_date', '>=', $period->start_date->toDateString())
            ->whereDate('session_date', '<=', $period->end_date->toDateString()));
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
