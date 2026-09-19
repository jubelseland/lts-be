<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Pages\ScholarshipStudents;
use App\Models\Scholarship;
use App\Models\StudentScholarship;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;

class ScholarshipStudentSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ScholarshipStudents::class;
    }

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $studentScholarshipTable = (new StudentScholarship)->getTable();
        $scholarshipTable = (new Scholarship)->getTable();
        $query = $this->getPageTableQuery()
            ->where("{$studentScholarshipTable}.tenant_id", $tenantId);
        $studentCount = (clone $query)
            ->distinct()
            ->count("{$studentScholarshipTable}.student_id");
        $activeStudentCount = (clone $query)
            ->where("{$studentScholarshipTable}.is_active", true)
            ->distinct()
            ->count("{$studentScholarshipTable}.student_id");
        $scholarshipCategoryCount = (clone $query)
            ->distinct()
            ->count("{$studentScholarshipTable}.scholarship_id");
        $totalFixedAmount = (clone $query)
            ->join($scholarshipTable, "{$scholarshipTable}.id", '=', "{$studentScholarshipTable}.scholarship_id")
            ->where("{$scholarshipTable}.tenant_id", $tenantId)
            ->where("{$scholarshipTable}.discount_type", 'fixed')
            ->sum("{$scholarshipTable}.discount_value");

        return [
            $this->stat('Jumlah siswa', $this->countValue($studentCount), 'Siswa unik penerima beasiswa', Heroicon::OutlinedUsers, 'primary'),
            $this->stat('Total nominal beasiswa', $this->moneyValue($totalFixedAmount), 'Akumulasi nominal tetap pada daftar penerima', Heroicon::OutlinedBanknotes, 'success'),
            $this->stat('Penerima aktif', $this->countValue($activeStudentCount), 'Siswa dengan beasiswa aktif', Heroicon::OutlinedCheckCircle, 'info'),
            $this->stat('Kategori beasiswa', $this->countValue($scholarshipCategoryCount), 'Jenis beasiswa yang diberikan', Heroicon::OutlinedRectangleStack, 'gray'),
        ];
    }

    private function moneyValue(mixed $value): string
    {
        return 'Rp' . number_format((float) $value, 0, ',', '.');
    }
}
