<?php

use App\Models\StudentScholarship;
use App\Services\ScholarshipBillDiscount;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Tagihan yang terbit sebelum beasiswa siswa dicatat belum pernah dipotong. Sesuaikan semua tagihan
     * yang belum dibayar milik penerima beasiswa agar mengikuti aturan potongan yang berlaku sekarang.
     */
    public function up(): void
    {
        $discounts = app(ScholarshipBillDiscount::class);

        StudentScholarship::query()
            ->select(['tenant_id', 'student_id'])
            ->distinct()
            ->get()
            ->groupBy('tenant_id')
            ->each(fn ($recipients, string $tenantId): int => $discounts->adjustUnpaidBillsForStudents(
                $tenantId,
                $recipients->pluck('student_id')->map(static fn (mixed $studentId): string => (string) $studentId)->all(),
            ));
    }

    public function down(): void
    {
        //
    }
};
