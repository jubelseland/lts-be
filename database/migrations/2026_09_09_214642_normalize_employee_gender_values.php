<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'male' => 'laki-laki',
            'm' => 'laki-laki',
            'laki laki' => 'laki-laki',
            'female' => 'perempuan',
            'f' => 'perempuan',
        ] as $legacy => $canonical) {
            DB::table('employees')
                ->whereRaw('LOWER(TRIM(gender)) = ?', [$legacy])
                ->update(['gender' => $canonical]);
        }
    }

    public function down(): void
    {
        // Canonical gender values are intentionally not reverted during rollback.
    }
};
