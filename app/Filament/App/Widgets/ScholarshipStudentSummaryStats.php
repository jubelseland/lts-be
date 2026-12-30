<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Pages\ScholarshipStudents;
use App\Models\FinanceBill;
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
        $totalBillDiscount = (float) FinanceBill::query()
            ->where('tenant_id', $tenantId)
            ->where('status', '!=', 'cancelled')
            ->where('discount_amount', '>', 0)
            ->whereIn('student_id', (clone $query)->reorder()->select("{$studentScholarshipTable}.student_id"))
            ->sum('discount_amount');

        return [
            $this->stat('Jumlah siswa', $this->countValue($studentCount), 'Siswa unik penerima beasiswa', Heroicon::OutlinedUsers, 'primary'),
            $this->stat('Total potongan tagihan', $this->moneyValue($totalBillDiscount), 'Potongan beasiswa pada tagihan siswa di daftar ini', Heroicon::OutlinedBanknotes, 'success'),
            $this->stat('Penerima aktif', $this->countValue($activeStudentCount), 'Siswa dengan beasiswa aktif', Heroicon::OutlinedCheckCircle, 'info'),
            $this->stat('Kategori beasiswa', $this->countValue($scholarshipCategoryCount), 'Jenis beasiswa yang diberikan', Heroicon::OutlinedRectangleStack, 'gray'),
        ];
    }

    private function moneyValue(mixed $value): string
    {
        return 'Rp' . number_format((float) $value, 0, ',', '.');
    }
}
