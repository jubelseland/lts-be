<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->normalizeColumn('students', 'gender', [
            'l' => 'male',
            'laki-laki' => 'male',
            'laki laki' => 'male',
            'm' => 'male',
            'p' => 'female',
            'perempuan' => 'female',
            'f' => 'female',
        ]);
        $this->normalizeColumn('students', 'religion', [
            'islam' => 'islam',
            'kristen' => 'kristen',
            'katolik' => 'katolik',
            'hindu' => 'hindu',
            'buddha' => 'buddha',
            'konghucu' => 'konghucu',
            'lainnya' => 'lainnya',
        ]);
        $this->normalizeColumn('students', 'registration_status', [
            'draf' => 'draft',
            'diajukan' => 'submitted',
            'sedang ditinjau' => 'under_review',
            'diterima' => 'accepted',
            'ditolak' => 'rejected',
            'daftar tunggu' => 'waitlisted',
        ]);
        $this->normalizeColumn('students', 'player_status', [
            'menunggu' => 'pending',
            'aktif' => 'active',
            'tidak aktif' => 'inactive',
            'alumni' => 'alumni',
        ]);
        $this->normalizeColumn('employees', 'employment_status', [
            'aktif' => 'active',
            'tidak aktif' => 'inactive',
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Legacy values are intentionally not restored during rollback.
    }

    /** @param array<string, string> $values */
    private function normalizeColumn(string $table, string $column, array $values): void
    {
        foreach ($values as $legacy => $canonical) {
            DB::table($table)
                ->whereRaw('LOWER(TRIM(' . $column . ')) = ?', [$legacy])
                ->update([$column => $canonical]);
        }
    }
};
