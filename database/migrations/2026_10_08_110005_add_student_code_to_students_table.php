<?php

use App\Services\StudentCodeGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('student_code', 6)->nullable()->after('id');
            $table->unique('student_code', 'students_student_code_unique');
        });

        $generator = app(StudentCodeGenerator::class);

        DB::table('students')
            ->select(['id', 'tenant_id'])
            ->whereNull('student_code')
            ->orderBy('id')
            ->chunkById(200, function (Collection $students) use ($generator): void {
                $tenantNames = DB::table('tenants')
                    ->whereIn('id', $students->pluck('tenant_id')->unique())
                    ->pluck('name', 'id');

                foreach ($students as $student) {
                    $studentCode = $generator->generate(
                        (string) $student->tenant_id,
                        $tenantNames->get($student->tenant_id),
                    );

                    DB::table('students')
                        ->where('id', $student->id)
                        ->update(['student_code' => $studentCode]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique('students_student_code_unique');
            $table->dropColumn('student_code');
        });
    }
};
