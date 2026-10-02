<?php

use App\Http\Controllers\EmployeeAttendanceExportController;
use App\Http\Controllers\EmployeeExportController;
use App\Http\Controllers\EmployeeImportTemplateController;
use App\Http\Controllers\EmployeeLeaveExportController;
use App\Http\Controllers\FinanceBillReceiptController;
use App\Http\Controllers\FinancePaymentExportController;
use App\Http\Controllers\GlobalSquadStudentImportTemplateController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InjuryExportController;
use App\Http\Controllers\MarketplaceOrderExportController;
use App\Http\Controllers\ScholarshipStudentExportController;
use App\Http\Controllers\SquadsStudentExportController;
use App\Http\Controllers\SquadStudentExportController;
use App\Http\Controllers\SquadStudentImportTemplateController;
use App\Http\Controllers\StudentAttendanceExportController;
use App\Http\Controllers\StudentExportController;
use App\Http\Controllers\StudentImportTemplateController;
use App\Http\Controllers\StudentLeaveExportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/ssb/{slug}', [HomeController::class, 'showSsb'])->name('ssb.detail');
Route::get('/berita/{slug}', [HomeController::class, 'showNews'])->name('news.detail');
Route::get('/news/{slug}', [HomeController::class, 'showNews']);

Route::redirect('login-redirect', 'login')->name('login');

Route::middleware('auth')
    ->get('app/students/import-template', StudentImportTemplateController::class)
    ->name('students.import-template');

Route::middleware('auth')->group(function (): void {
    Route::get('app/students/export', StudentExportController::class)->name('students.export');
    Route::get('app/employees/import-template', EmployeeImportTemplateController::class)->name('employees.import-template');
    Route::get('app/employees/export', EmployeeExportController::class)->name('employees.export');
    Route::get('app/employee-attendances/export', EmployeeAttendanceExportController::class)->name('employee-attendances.export');
    Route::get('app/employee-leaves/export', EmployeeLeaveExportController::class)->name('employee-leaves.export');
    Route::get('app/finance-payments/export', FinancePaymentExportController::class)->name('finance-payments.export');
    Route::get('app/finance-bills/{bill}/receipt', FinanceBillReceiptController::class)->name('finance-bills.receipt');
    Route::get('app/student-attendances/export', StudentAttendanceExportController::class)->name('student-attendances.export');
    Route::get('app/student-leaves/export', StudentLeaveExportController::class)->name('student-leaves.export');
    Route::get('app/injuries/export', InjuryExportController::class)->name('injuries.export');
    Route::get('app/scholarship-students/export', ScholarshipStudentExportController::class)->name('scholarship-students.export');
    Route::get('app/marketplace-orders-export', MarketplaceOrderExportController::class)->name('marketplace-orders.export');
    Route::get('app/teams/students/import-template', GlobalSquadStudentImportTemplateController::class)->name('teams.students.global-import-template');
    Route::get('app/teams/students/export', SquadsStudentExportController::class)->name('teams.students.export-all');
    Route::get('app/teams/{squad}/students/import-template', SquadStudentImportTemplateController::class)->name('teams.students.import-template');
    Route::get('app/teams/{squad}/students/export', SquadStudentExportController::class)->name('teams.students.export');
});

Route::get('/dev/seed', function (Request $request) {
    $expectedSecret = config('app.seed_secret', env('SEED_SECRET', 'topskor-seed-2026'));
    $secret = $request->query('secret') ?? $request->header('X-Seed-Secret');

    if (! $secret || ! hash_equals((string) $expectedSecret, (string) $secret)) {
        abort(403, 'Unauthorized: Invalid seed secret token.');
    }

    if (app()->environment('production') && ! $request->boolean('force_production')) {
        abort(403, 'Forbidden in production environment.');
    }

    try {
        $exitCode = Artisan::call('db:seed', [
            '--class' => 'DevelopmentFeatureDataSeeder',
            '--force' => true,
        ]);
        $output = Artisan::output();

        return response()->json([
            'status' => 'success',
            'exit_code' => $exitCode,
            'message' => 'Development feature data seeder executed successfully.',
            'output' => array_values(array_filter(explode("\n", trim($output)))),
        ]);
    } catch (Throwable $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ], 500);
    }
})->name('dev.seed');
