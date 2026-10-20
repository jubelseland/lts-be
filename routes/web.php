<?php

use App\Http\Controllers\EmployeeAttendanceExportController;
use App\Http\Controllers\EmployeeExportController;
use App\Http\Controllers\EmployeeImportTemplateController;
use App\Http\Controllers\EmployeeLeaveExportController;
use App\Http\Controllers\FilamentPushTokenController;
use App\Http\Controllers\FinanceBillExportController;
use App\Http\Controllers\FinanceBillReceiptController;
use App\Http\Controllers\FinancePaymentAttemptExportController;
use App\Http\Controllers\FinancePaymentExportController;
use App\Http\Controllers\FirebaseMessagingServiceWorkerController;
use App\Http\Controllers\GlobalSquadStudentImportTemplateController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InjuryExportController;
use App\Http\Controllers\MarketplaceOrderExportController;
use App\Http\Controllers\MarketplaceProductExportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PlayerAchievementExportController;
use App\Http\Controllers\PlayerReportExportController;
use App\Http\Controllers\ScheduleExportController;
use App\Http\Controllers\ScholarshipStudentExportController;
use App\Http\Controllers\SquadsStudentExportController;
use App\Http\Controllers\SquadStudentExportController;
use App\Http\Controllers\SquadStudentImportTemplateController;
use App\Http\Controllers\StudentAttendanceExportController;
use App\Http\Controllers\StudentExportController;
use App\Http\Controllers\StudentImportTemplateController;
use App\Http\Controllers\StudentLeaveExportController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/ssb/{slug}', [HomeController::class, 'showSsb'])->name('ssb.detail');
Route::get('/berita/{slug}', [HomeController::class, 'showNews'])->name('news.detail');
Route::get('/news/{slug}', [HomeController::class, 'showNews']);
Route::get('firebase-messaging-sw.js', FirebaseMessagingServiceWorkerController::class)->name('firebase.messaging.service-worker');

Route::redirect('login-redirect', 'login')->name('login');

Route::middleware('auth')
    ->get('app/students/import-template', StudentImportTemplateController::class)
    ->name('students.import-template');

Route::middleware('auth')->group(function (): void {
    Route::post('app/push-tokens', [FilamentPushTokenController::class, 'store'])->name('filament.push-tokens.store');
    Route::delete('app/push-tokens/{registration}', [FilamentPushTokenController::class, 'destroy'])->name('filament.push-tokens.destroy');
    Route::get('app/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::patch('app/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::delete('app/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::post('app/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::get('app/students/export', StudentExportController::class)->name('students.export');
    Route::get('app/employees/import-template', EmployeeImportTemplateController::class)->name('employees.import-template');
    Route::get('app/employees/export', EmployeeExportController::class)->name('employees.export');
    Route::get('app/employee-attendances/export', EmployeeAttendanceExportController::class)->name('employee-attendances.export');
    Route::get('app/employee-leaves/export', EmployeeLeaveExportController::class)->name('employee-leaves.export');
    Route::get('app/finance-bills-export', FinanceBillExportController::class)->name('finance-bills.export');
    Route::get('app/finance-payment-attempts/export', FinancePaymentAttemptExportController::class)->name('finance-payment-attempts.export');
    Route::get('app/finance-payments/export', FinancePaymentExportController::class)->name('finance-payments.export');
    Route::get('app/finance-bills/{bill}/receipt.pdf', [FinanceBillReceiptController::class, 'pdf'])->name('finance-bills.receipt.pdf');
    Route::get('app/student-attendances/export', StudentAttendanceExportController::class)->name('student-attendances.export');
    Route::get('app/student-leaves/export', StudentLeaveExportController::class)->name('student-leaves.export');
    Route::get('app/injuries/export', InjuryExportController::class)->name('injuries.export');
    Route::get('app/scholarship-students/export', ScholarshipStudentExportController::class)->name('scholarship-students.export');
    Route::get('app/marketplace-orders-export', MarketplaceOrderExportController::class)->name('marketplace-orders.export');
    Route::get('app/marketplace-products/export', MarketplaceProductExportController::class)->name('marketplace-products.export');
    Route::get('app/player-reports/export', PlayerReportExportController::class)->name('player-reports.export');
    Route::get('app/player-achievements/export', PlayerAchievementExportController::class)->name('player-achievements.export');
    Route::get('app/schedules/export', ScheduleExportController::class)->name('schedules.export');
    Route::get('app/teams/students/import-template', GlobalSquadStudentImportTemplateController::class)->name('teams.students.global-import-template');
    Route::get('app/teams/students/export', SquadsStudentExportController::class)->name('teams.students.export-all');
    Route::get('app/teams/{squad}/students/import-template', SquadStudentImportTemplateController::class)->name('teams.students.import-template');
    Route::get('app/teams/{squad}/students/export', SquadStudentExportController::class)->name('teams.students.export');
});
